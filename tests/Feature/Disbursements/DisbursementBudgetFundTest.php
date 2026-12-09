<?php

use App\Enums\BudgetEntryKind;
use App\Enums\Currency;
use App\Enums\ExternalCaseStatus;
use App\Models\BudgetFund;
use App\Models\CaseStudy;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\Governorate;
use App\Models\GovernorateBudgetEntry;
use App\Services\Budgets\BudgetCardService;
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
    $this->governorate = Governorate::factory()->create();
    $this->fund = Kit::seedFunds()[0];
    $this->off = BudgetFund::query()->create(['name' => 'بند موقوف تجريبي', 'sort_order' => 9, 'is_active' => false]);
    $this->committee = Ext::user(['disbursements.view', 'disbursements.approve', 'disbursements.revert'], $this->governorate);
});

afterEach(fn () => FakeViteManifest::remove());

function fundStudy(Governorate $governorate, array $override = []): CaseStudy
{
    return CaseStudy::factory()->create(['governorate_id' => $governorate->id] + $override);
}

function fundBatchCase(Governorate $governorate, array $override = []): ExternalCase
{
    $batch = ExternalCaseBatch::factory()->create(['governorate_id' => $governorate->id]);

    return ExternalCase::factory()->create([
        'governorate_id' => $governorate->id, 'batch_id' => $batch->id, 'status' => ExternalCaseStatus::InBatch,
        'amount' => '150.50', 'currency' => Currency::Ils, ...$override,
    ]);
}

/** @return array<string, mixed> the approve dialog of a case study */
function fundApproval(array $override = []): array
{
    return ['amount' => '250.50', 'currency' => 'ILS'] + $override;
}

it('charges the chosen active fund to the study and audits the old and new fund', function () {
    $study = fundStudy($this->governorate);

    $this->actingAs($this->committee)->post(route('disbursements.approve', $study), fundApproval(['budget_fund_id' => $this->fund->id]))
        ->assertSessionHasNoErrors();

    $entry = Activity::query()->where('log_name', 'case_study')->sole();
    expect($study->fresh()->budget_fund_id)->toBe($this->fund->id)
        ->and($entry->attribute_changes['attributes']['budget_fund_id'])->toBe($this->fund->id)
        ->and($entry->attribute_changes['old']['budget_fund_id'] ?? null)->toBeNull();
});

it('leaves the study on its governorate when no fund is sent', function (?string $value) {
    $study = fundStudy($this->governorate);

    $this->actingAs($this->committee)->post(route('disbursements.approve', $study), fundApproval(['budget_fund_id' => $value]))
        ->assertSessionHasNoErrors();

    expect($study->fresh()->budget_fund_id)->toBeNull();
})->with([[null], ['']]);

it('refuses an inactive or unknown fund for a study', function (string $which) {
    $study = fundStudy($this->governorate);
    $id = $which === 'inactive' ? $this->off->id : 999999;

    $this->actingAs($this->committee)->postJson(route('disbursements.approve', $study), fundApproval(['budget_fund_id' => $id]))
        ->assertUnprocessable()->assertJsonValidationErrors('budget_fund_id');

    expect($study->fresh()->budget_fund_id)->toBeNull()->and($study->fresh()->status->value)->toBe('pending');
})->with(['inactive', 'unknown']);

it('clears the fund of a study when it is reverted and audits the old fund', function () {
    $study = CaseStudy::factory()->disbursed()->create(['governorate_id' => $this->governorate->id, 'budget_fund_id' => $this->fund->id]);

    $this->actingAs($this->committee)->post(route('disbursements.revert', $study), ['reason' => 'سبب التراجع'])->assertSessionHasNoErrors();

    $entry = Activity::query()->where('log_name', 'case_study')->latest('id')->first();
    expect($study->fresh()->budget_fund_id)->toBeNull()
        ->and($entry->attribute_changes['old']['budget_fund_id'])->toBe($this->fund->id);
});

it('charges the chosen active fund to a humanitarian case and audits it', function () {
    $case = fundBatchCase($this->governorate);

    $this->actingAs($this->committee)->post(route('external-disbursements.approve', $case), ['budget_fund_id' => $this->fund->id])
        ->assertSessionHasNoErrors();

    $entry = Activity::query()->where('subject_type', ExternalCase::class)->where('event', 'status_changed')->sole();
    expect($case->fresh()->budget_fund_id)->toBe($this->fund->id)
        ->and($entry->attribute_changes['attributes']['budget_fund_id'])->toBe($this->fund->id)
        ->and($entry->attribute_changes['old']['budget_fund_id'] ?? null)->toBeNull();
});

it('leaves a humanitarian case on its governorate when no fund is sent', function () {
    $case = fundBatchCase($this->governorate);

    $this->actingAs($this->committee)->post(route('external-disbursements.approve', $case))->assertSessionHasNoErrors();

    expect($case->fresh()->status)->toBe(ExternalCaseStatus::Disbursed)->and($case->fresh()->budget_fund_id)->toBeNull();
});

it('refuses an inactive or unknown fund for a humanitarian case', function (string $which) {
    $case = fundBatchCase($this->governorate);
    $id = $which === 'inactive' ? $this->off->id : 999999;

    $this->actingAs($this->committee)->postJson(route('external-disbursements.approve', $case), ['budget_fund_id' => $id])
        ->assertUnprocessable()->assertJsonValidationErrors('budget_fund_id');

    expect($case->fresh()->status)->toBe(ExternalCaseStatus::InBatch)->and($case->fresh()->budget_fund_id)->toBeNull();
})->with(['inactive', 'unknown']);

it('clears the fund of a humanitarian case when it is reverted', function () {
    $case = fundBatchCase($this->governorate, ['status' => ExternalCaseStatus::Disbursed, 'budget_fund_id' => $this->fund->id, 'disbursed_at' => now()]);

    $this->actingAs($this->committee)->post(route('external-disbursements.revert', $case), ['reason' => 'سبب التراجع'])->assertSessionHasNoErrors();

    $entry = Activity::query()->where('subject_type', ExternalCase::class)->where('event', 'status_changed')->latest('id')->first();
    expect($case->fresh()->budget_fund_id)->toBeNull()
        ->and($entry->attribute_changes['old']['budget_fund_id'])->toBe($this->fund->id);
});

it('reports the spending of a fund-charged record under the fund and not under its governorate', function () {
    $other = Governorate::factory()->create();
    CaseStudy::factory()->disbursed()->create([
        'governorate_id' => $this->governorate->id, 'currency' => Currency::Ils, 'amount' => '70.00',
        'disbursed_at' => '2026-02-10 09:00:00', 'budget_fund_id' => $this->fund->id,
    ]);
    ExternalCase::factory()->disbursed()->create([
        'governorate_id' => $this->governorate->id, 'currency' => Currency::Ils, 'amount' => '30.50',
        'disbursed_at' => '2026-02-11 09:00:00', 'budget_fund_id' => $this->fund->id,
    ]);
    CaseStudy::factory()->disbursed()->create([
        'governorate_id' => $other->id, 'currency' => Currency::Ils, 'amount' => '12.00', 'disbursed_at' => '2026-02-12 09:00:00',
    ]);

    $report = app(BudgetReportService::class)->report(new BudgetPeriod(new BudgetMonth(2026, 2), Currency::Ils));
    $spent = collect($report['rows'])->pluck('spent', 'key');

    expect($spent['f'.$this->fund->id])->toBe('100.50')
        ->and($spent['g'.$this->governorate->id])->toBe('0.00')
        ->and($spent['g'.$other->id])->toBe('12.00')
        ->and($report['total']['spent'])->toBe('112.50');
});

it('gives the card the remaining of every active fund, and of the own governorate', function () {
    $this->travelTo('2026-03-15 10:00:00');
    $entry = fn (?int $governorate, ?int $fund, string $amount) => GovernorateBudgetEntry::query()->create([
        'governorate_id' => $governorate, 'budget_fund_id' => $fund, 'currency' => 'ILS', 'kind' => BudgetEntryKind::Monthly,
        'budget_month' => '2026-03-01', 'amount' => $amount, 'entry_date' => '2026-03-01',
    ]);
    $entry($this->governorate->id, null, '50.00');
    $entry(null, $this->fund->id, '300.00');
    CaseStudy::factory()->disbursed()->create([
        'governorate_id' => $this->governorate->id, 'currency' => Currency::Ils, 'amount' => '100.00',
        'disbursed_at' => '2026-03-10 09:00:00', 'budget_fund_id' => $this->fund->id,
    ]);

    $card = app(BudgetCardService::class)->forCard($this->governorate->id, '10.00', Currency::Ils);
    $funds = collect($card['funds'])->keyBy('id');
    $left = fn (array $remaining): array => collect($remaining)->pluck('remaining', 'currency')->sortKeys()->all();

    expect($funds->keys()->all())->not->toContain($this->off->id)->toContain($this->fund->id)
        ->and($left($funds[$this->fund->id]['remaining']))->toBe(['ILS' => '200.00', 'USD' => '0.00'])
        ->and($left($card['remaining']))->toBe(['ILS' => '50.00', 'USD' => '0.00'])
        ->and($card['warning'])->toBeNull();
});

it('keeps the super admin able to charge a fund on a study', function () {
    $study = fundStudy($this->governorate);

    $this->actingAs(AuthorizationHelpers::superAdmin())->post(route('disbursements.approve', $study), fundApproval(['budget_fund_id' => $this->fund->id]))
        ->assertSessionHasNoErrors();

    expect($study->fresh()->budget_fund_id)->toBe($this->fund->id);
});
