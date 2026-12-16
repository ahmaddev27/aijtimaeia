<?php

use App\Enums\BudgetEntryKind;
use App\Enums\Currency;
use App\Enums\ExternalCaseStatus;
use App\Models\CaseStudy;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\Governorate;
use App\Models\GovernorateBudgetEntry;
use App\Services\Budgets\BudgetCardService;
use App\Services\Budgets\BudgetLineRef;
use App\Services\Budgets\BudgetMonth;
use App\Services\Budgets\BudgetPeriod;
use App\Services\Budgets\BudgetReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\BudgetTestKit as Kit;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    $this->own = Governorate::factory()->create();
    $this->other = Governorate::factory()->create();
    $this->off = Governorate::factory()->create(['is_active' => false]);
    $this->fund = Kit::seedFunds()[0];
    $this->committee = Ext::user(['disbursements.view', 'disbursements.approve', 'disbursements.revert'], $this->own);
});

afterEach(fn () => FakeViteManifest::remove());

function lineStudy(Governorate $governorate): CaseStudy
{
    return CaseStudy::factory()->create(['governorate_id' => $governorate->id]);
}

function lineCase(Governorate $governorate, array $override = []): ExternalCase
{
    $batch = ExternalCaseBatch::factory()->create(['governorate_id' => $governorate->id]);

    return ExternalCase::factory()->create([
        'governorate_id' => $governorate->id, 'batch_id' => $batch->id, 'status' => ExternalCaseStatus::InBatch,
        'amount' => '150.50', 'currency' => Currency::Ils, ...$override,
    ]);
}

/** @return array<string, string> the dialog's amount and currency */
function lineApproval(array $override = []): array
{
    return ['amount' => '250.50', 'currency' => 'ILS'] + $override;
}

function lineSpent(int $year, int $month, Currency $currency = Currency::Ils): array
{
    $report = app(BudgetReportService::class)->report(new BudgetPeriod(new BudgetMonth($year, $month), $currency));

    return collect($report['rows'])->keyBy('key')->all();
}

it('charges a study to another active governorate, audits it and leaves the record governorate alone', function () {
    $study = lineStudy($this->own);

    $this->actingAs($this->committee)->post(route('disbursements.approve', $study), lineApproval(['budget_governorate_id' => $this->other->id]))
        ->assertSessionHasNoErrors();

    $entry = Activity::query()->where('log_name', 'case_study')->where('event', 'status_changed')->latest('id')->first();
    expect($study->fresh()->budget_governorate_id)->toBe($this->other->id)
        ->and($study->fresh()->governorate_id)->toBe($this->own->id)
        ->and($entry->attribute_changes['attributes']['budget_governorate_id'])->toBe($this->other->id)
        ->and($entry->attribute_changes['old']['budget_governorate_id'] ?? null)->toBeNull();
});

it('moves the spending and the carry-over of the next month to the chosen governorate', function () {
    Kit::study($this->own->id, Currency::Ils, '70.00', '2026-02-10 09:00:00', null, $this->other->id);
    Kit::external($this->own->id, Currency::Ils, '30.50', '2026-02-11 09:00:00', null, $this->other->id);
    Kit::study($this->own->id, Currency::Ils, '5.00', '2026-02-12 09:00:00');

    $february = lineSpent(2026, 2);
    $march = lineSpent(2026, 3);

    expect($february['g'.$this->other->id]['spent'])->toBe('100.50')
        ->and($february['g'.$this->own->id]['spent'])->toBe('5.00')
        ->and($march['g'.$this->other->id]['carried'])->toBe('-100.50')
        ->and($march['g'.$this->own->id]['carried'])->toBe('-5.00');
});

it('shows the chosen governorate line page figures from the same calculator', function () {
    Kit::monthly(BudgetLineRef::governorate($this->other->id), Currency::Ils, '500.00', '2026-02');
    Kit::study($this->own->id, Currency::Ils, '70.00', '2026-02-10 09:00:00', null, $this->other->id);

    $line = app(BudgetReportService::class)->lineOf(BudgetLineRef::governorate($this->other->id), new BudgetPeriod(new BudgetMonth(2026, 2), Currency::Ils));
    $own = app(BudgetReportService::class)->lineOf(BudgetLineRef::governorate($this->own->id), new BudgetPeriod(new BudgetMonth(2026, 2), Currency::Ils));

    expect($line->spent)->toBe(7000)->and($own->spent)->toBe(0);
});

it('keeps the default: no chosen governorate is stored as null and the own line is charged', function () {
    $study = lineStudy($this->own);

    $this->actingAs($this->committee)->post(route('disbursements.approve', $study), lineApproval())->assertSessionHasNoErrors();

    expect($study->fresh()->budget_governorate_id)->toBeNull()->and($study->fresh()->budget_fund_id)->toBeNull();
});

it('refuses a fund and a governorate together with a message in Arabic', function () {
    $study = lineStudy($this->own);

    $this->actingAs($this->committee)->postJson(route('disbursements.approve', $study), lineApproval(['budget_governorate_id' => $this->other->id, 'budget_fund_id' => $this->fund->id]))
        ->assertUnprocessable()->assertJsonValidationErrors('budget_governorate_id');

    expect($study->fresh()->status->value)->toBe('pending')->and($study->fresh()->budget_governorate_id)->toBeNull();
});

it('refuses an inactive or unknown governorate', function (string $which) {
    $study = lineStudy($this->own);
    $id = $which === 'inactive' ? $this->off->id : 999999;

    $this->actingAs($this->committee)->postJson(route('disbursements.approve', $study), lineApproval(['budget_governorate_id' => $id]))
        ->assertUnprocessable()->assertJsonValidationErrors('budget_governorate_id');

    expect($study->fresh()->status->value)->toBe('pending');
})->with(['inactive', 'unknown']);

it('charges a study with no governorate to the chosen one', function () {
    $study = CaseStudy::factory()->create(['governorate_id' => null]);

    $this->actingAs(AuthorizationHelpers::superAdmin())->post(route('disbursements.approve', $study), lineApproval(['budget_governorate_id' => $this->other->id]))
        ->assertSessionHasNoErrors();

    expect($study->fresh()->budget_governorate_id)->toBe($this->other->id)->and($study->fresh()->governorate_id)->toBeNull();
});

it('clears the chosen governorate of a study when it is reverted and audits the old one', function () {
    $study = CaseStudy::factory()->disbursed()->create(['governorate_id' => $this->own->id, 'budget_governorate_id' => $this->other->id]);

    $this->actingAs($this->committee)->post(route('disbursements.revert', $study), ['reason' => 'سبب التراجع'])->assertSessionHasNoErrors();

    $entry = Activity::query()->where('log_name', 'case_study')->latest('id')->first();
    expect($study->fresh()->budget_governorate_id)->toBeNull()
        ->and($entry->attribute_changes['old']['budget_governorate_id'])->toBe($this->other->id);
});

it('charges a humanitarian case to another governorate and audits it', function () {
    $case = lineCase($this->own);

    $this->actingAs($this->committee)->post(route('external-disbursements.approve', $case), ['budget_governorate_id' => $this->other->id])
        ->assertSessionHasNoErrors();

    $entry = Activity::query()->where('subject_type', ExternalCase::class)->where('event', 'status_changed')->sole();
    expect($case->fresh()->budget_governorate_id)->toBe($this->other->id)
        ->and($case->fresh()->governorate_id)->toBe($this->own->id)
        ->and($entry->attribute_changes['attributes']['budget_governorate_id'])->toBe($this->other->id);
});

it('refuses both together and an inactive governorate for a humanitarian case', function (string $which) {
    $case = lineCase($this->own);
    $body = $which === 'both'
        ? ['budget_governorate_id' => $this->other->id, 'budget_fund_id' => $this->fund->id]
        : ['budget_governorate_id' => $this->off->id];

    $this->actingAs($this->committee)->postJson(route('external-disbursements.approve', $case), $body)
        ->assertUnprocessable()->assertJsonValidationErrors('budget_governorate_id');

    expect($case->fresh()->status)->toBe(ExternalCaseStatus::InBatch);
})->with(['both', 'inactive']);

it('clears the chosen governorate of a humanitarian case when it is reverted', function () {
    $case = lineCase($this->own, ['status' => ExternalCaseStatus::Disbursed, 'budget_governorate_id' => $this->other->id, 'disbursed_at' => now()]);

    $this->actingAs($this->committee)->post(route('external-disbursements.revert', $case), ['reason' => 'سبب التراجع'])->assertSessionHasNoErrors();

    $entry = Activity::query()->where('subject_type', ExternalCase::class)->where('event', 'status_changed')->latest('id')->first();
    expect($case->fresh()->budget_governorate_id)->toBeNull()
        ->and($entry->attribute_changes['old']['budget_governorate_id'])->toBe($this->other->id);
});

it('gives the card the other active governorates with what is left, own governorate and inactive ones left out', function () {
    $this->travelTo('2026-03-15 10:00:00');
    GovernorateBudgetEntry::query()->create([
        'governorate_id' => $this->other->id, 'budget_fund_id' => null, 'currency' => 'ILS', 'kind' => BudgetEntryKind::Monthly,
        'budget_month' => '2026-03-01', 'amount' => '300.00', 'entry_date' => '2026-03-01',
    ]);
    Kit::study($this->own->id, Currency::Ils, '100.00', '2026-03-10 09:00:00', null, $this->other->id);

    $card = app(BudgetCardService::class)->forCard($this->own->id, '10.00', Currency::Ils);
    $governorates = collect($card['governorates'])->keyBy('id');
    $left = collect($governorates[$this->other->id]['remaining'])->pluck('remaining', 'currency')->sortKeys()->all();

    expect($governorates->keys()->all())->toContain($this->other->id)->not->toContain($this->own->id)->not->toContain($this->off->id)
        ->and($left)->toBe(['ILS' => '200.00', 'USD' => '0.00']);
});
