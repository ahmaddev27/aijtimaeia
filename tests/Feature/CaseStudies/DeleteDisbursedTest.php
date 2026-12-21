<?php

use App\Enums\AuditLogName;
use App\Enums\CorrespondenceKind;
use App\Enums\Currency;
use App\Models\CaseStudy;
use App\Models\Correspondence;
use App\Models\Governorate;
use App\Models\User;
use Tests\Support\CorrespondenceHelpers as Corr;
use App\Services\Budgets\BudgetMonth;
use App\Services\Budgets\BudgetPeriod;
use App\Services\Budgets\BudgetReportService;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\Support\BudgetTestKit as Kit;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    FakeViteManifest::install();
});

afterEach(fn () => FakeViteManifest::remove());

function disbursedDeleter(bool $mayRevert = true): User
{
    foreach (['case_studies.delete', 'disbursements.revert'] as $name) {
        Permission::findOrCreate($name, 'web');
    }

    return User::factory()->create()->givePermissionTo($mayRevert ? ['case_studies.delete', 'disbursements.revert'] : ['case_studies.delete']);
}

/** A letter holding the given studies, as the pivot freezes them. */
function letterOf(CaseStudy ...$studies): Correspondence
{
    return numberedLetterOf(7, ...$studies);
}

function numberedLetterOf(int $number, CaseStudy ...$studies): Correspondence
{
    $letter = Correspondence::query()->create([
        'kind' => count($studies) > 1 ? CorrespondenceKind::Group : CorrespondenceKind::Individual,
        'outgoing_number' => $number, 'outgoing_year' => 2026, 'letter_date' => '2026-03-12',
        'governorate_id' => $studies[0]->governorate_id, 'governorate_name' => 'محافظة تجريبية', 'currency' => Currency::Ils,
        'total_amount' => '100.00', 'studies_count' => count($studies), 'recipient_name' => 'مستلم', 'signatory_name' => 'موقّع',
    ]);
    DB::table('correspondence_case_studies')->insert(array_map(fn (CaseStudy $study): array => [
        'correspondence_id' => $letter->id, 'case_study_id' => $study->id, 'amount' => '100.00', 'currency' => 'ILS',
        'full_name' => 'اسم تجريبي', 'national_id' => 'x',
    ], $studies));

    return $letter;
}

it('deletes a disbursed study with its letter, audits the reason and the money, and bumps the data version', function () {
    $governorate = Governorate::factory()->create();
    $study = Kit::study($governorate->id, Currency::Ils, '250.50', '2026-03-10 09:00:00');
    $letter = letterOf($study);
    $before = DataVersion::current();

    $this->actingAs(disbursedDeleter())->delete(route('case-studies.destroy', $study), ['reason' => 'رفض صاحب الحالة المساعدة'])
        ->assertRedirect(route('case-studies.index'));

    expect(CaseStudy::query()->find($study->id))->toBeNull()
        ->and(CaseStudy::withTrashed()->find($study->id)?->deleted_at)->not->toBeNull()
        ->and(Correspondence::query()->find($letter->id))->toBeNull()
        ->and(DB::table('correspondence_case_studies')->count())->toBe(0)
        ->and(DataVersion::current())->toBeGreaterThan($before);

    $entry = Activity::query()->where('log_name', AuditLogName::CaseStudy->value)->where('event', 'deleted')->sole();
    expect($entry->subject_id)->toBe($study->id)
        ->and($entry->properties['reason'])->toBe('رفض صاحب الحالة المساعدة')
        ->and($entry->properties['status'])->toBe('disbursed')
        ->and($entry->properties['amount'])->toBe('250.50')
        ->and($entry->properties['currency'])->toBe('ILS')
        ->and($entry->properties['budget_governorate_id'])->toBe($governorate->id)
        ->and($entry->properties['letters'])->toBe(['7/2026 (12-03-2026)']);
});

it('keeps the outgoing number of the deleted letter reserved', function () {
    $study = Kit::study(Governorate::factory()->create()->id, Currency::Ils, '10.00');
    letterOf($study);

    $this->actingAs(disbursedDeleter())->delete(route('case-studies.destroy', $study), ['reason' => 'سبب'])->assertRedirect();

    expect(CaseStudy::withTrashed()->whereKey($study->id)->value('outgoing_number'))->toBe($study->outgoing_number);
});

it('records the fund a disbursed study was paid from', function () {
    Kit::seedFunds();
    $fund = Kit::fund(Kit::CENTRAL);
    $study = Kit::study(Governorate::factory()->create()->id, Currency::Usd, '40.00', '2026-03-10 09:00:00', $fund->id);

    $this->actingAs(disbursedDeleter())->delete(route('case-studies.destroy', $study), ['reason' => 'سبب'])->assertRedirect();

    $entry = Activity::query()->where('event', 'deleted')->sole();
    expect($entry->properties['budget_fund_id'])->toBe($fund->id)->and($entry->properties)->not->toHaveKey('budget_governorate_id');
});

it('refuses a disbursed study without a reason, with the message in Arabic', function (array $body) {
    $study = Kit::study(Governorate::factory()->create()->id, Currency::Ils, '10.00');

    $this->actingAs(disbursedDeleter())->deleteJson(route('case-studies.destroy', $study), $body)
        ->assertUnprocessable()
        ->assertJsonPath('errors.reason.0', __('case_studies.delete.reason_required'));

    expect(CaseStudy::query()->find($study->id))->not->toBeNull()
        ->and(Activity::query()->where('event', 'deleted')->count())->toBe(0);
})->with(['no reason' => [[]], 'blank reason' => [['reason' => '   ']]]);

it('refuses a reason longer than 500 characters', function () {
    $study = Kit::study(Governorate::factory()->create()->id, Currency::Ils, '10.00');

    $this->actingAs(disbursedDeleter())->deleteJson(route('case-studies.destroy', $study), ['reason' => str_repeat('ا', 501)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reason']);
});

it('answers 403 for a user who may delete but not revert a disbursement, and still lets them delete a pending study', function () {
    $paid = Kit::study(Governorate::factory()->create()->id, Currency::Ils, '10.00');
    $pending = CaseStudy::factory()->create();
    $user = disbursedDeleter(mayRevert: false);

    $this->actingAs($user)->deleteJson(route('case-studies.destroy', $paid), ['reason' => 'سبب'])->assertForbidden();
    expect(CaseStudy::query()->find($paid->id))->not->toBeNull();

    $this->actingAs($user)->delete(route('case-studies.destroy', $pending))->assertRedirect();
    expect(CaseStudy::query()->find($pending->id))->toBeNull();
});

it('refuses to delete a letter that holds other studies, and changes nothing', function () {
    $governorate = Governorate::factory()->create();
    $first = Kit::study($governorate->id, Currency::Ils, '10.00');
    $second = Kit::study($governorate->id, Currency::Ils, '20.00');
    $letter = letterOf($first, $second);

    $this->actingAs(disbursedDeleter())->deleteJson(route('case-studies.destroy', $first), ['reason' => 'سبب'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.status.0', __('case_studies.delete.letter_shared', ['number' => '7/2026']));

    expect(CaseStudy::query()->find($first->id))->not->toBeNull()
        ->and(Correspondence::query()->find($letter->id))->not->toBeNull()
        ->and(DB::table('correspondence_case_studies')->count())->toBe(2)
        ->and(Activity::query()->where('event', 'deleted')->count())->toBe(0);
});

it('gives the amount back in the month it was disbursed and grows the next carry-over', function (string $kind) {
    Kit::seedFunds();
    $governorate = Governorate::factory()->create();
    $line = $kind === 'fund' ? Kit::fundLine(Kit::CENTRAL) : Kit::governorateLine($governorate->id);
    $fundId = $kind === 'fund' ? Kit::fund(Kit::CENTRAL)->id : null;
    Kit::monthly($line, Currency::Ils, '1000.00', '2026-03');
    Kit::monthly($line, Currency::Ils, '1000.00', '2026-04');
    $keep = Kit::study($governorate->id, Currency::Ils, '100.00', '2026-03-10 09:00:00', $fundId);
    $refused = Kit::study($governorate->id, Currency::Ils, '250.00', '2026-03-12 09:00:00', $fundId);
    $row = fn (int $month): array => collect(app(BudgetReportService::class)->report(new BudgetPeriod(new BudgetMonth(2026, $month), Currency::Ils))['rows'])->firstWhere('key', $line->key());

    expect($row(3)['spent'])->toBe('350.00')->and($row(4)['carried'])->toBe('650.00');

    $this->actingAs(disbursedDeleter())->delete(route('case-studies.destroy', $refused), ['reason' => 'رفض الصرف'])->assertRedirect();

    expect($row(3)['spent'])->toBe('100.00')
        ->and($row(3)['remaining'])->toBe('900.00')
        ->and($row(4)['carried'])->toBe('900.00')
        ->and(CaseStudy::query()->find($keep->id))->not->toBeNull();
})->with(['governorate' => ['governorate'], 'fund' => ['fund']]);

it('tells the study page whether the delete of a disbursed study is allowed', function (bool $mayRevert) {
    $study = Kit::study(Governorate::factory()->create()->id, Currency::Ils, '10.00');
    $user = disbursedDeleter($mayRevert)->givePermissionTo(Permission::findOrCreate('case_studies.view', 'web'));

    $this->actingAs($user)->get(route('case-studies.show', $study))
        ->assertInertia(fn ($page) => $page->where('can_delete', true)->where('can_delete_disbursed', $mayRevert));
})->with([true, false]);

it('deletes every letter of a disbursed study that has two', function () {
    $study = Kit::study(Governorate::factory()->create()->id, Currency::Ils, '10.00');
    numberedLetterOf(7, $study);
    numberedLetterOf(8, $study);

    $this->actingAs(disbursedDeleter())->delete(route('case-studies.destroy', $study), ['reason' => 'سبب'])->assertRedirect();

    expect(Correspondence::query()->count())->toBe(0)
        ->and(DB::table('correspondence_case_studies')->count())->toBe(0)
        ->and(Activity::query()->where('event', 'deleted')->sole()->properties['letters'])->toHaveCount(2);
});

it('answers 404 to a second delete of the same study and audits once', function () {
    $study = Kit::study(Governorate::factory()->create()->id, Currency::Ils, '10.00');
    $user = disbursedDeleter();

    $this->actingAs($user)->delete(route('case-studies.destroy', $study), ['reason' => 'سبب'])->assertRedirect();
    $this->actingAs($user)->deleteJson(route('case-studies.destroy', $study), ['reason' => 'سبب'])->assertNotFound();

    expect(Activity::query()->where('event', 'deleted')->count())->toBe(1);
});

it('serves can.delete_disbursed on the list only to a user with both permissions', function (bool $mayRevert) {
    $user = disbursedDeleter($mayRevert)->givePermissionTo(Permission::findOrCreate('case_studies.view', 'web'));

    $this->actingAs($user)->get(route('case-studies.index'))
        ->assertInertia(fn ($page) => $page->where('can.delete', true)->where('can.delete_disbursed', $mayRevert));
})->with([true, false]);

it('leaves the old letter of a reverted study readable after the study is deleted', function () {
    Corr::recipient();
    $study = CaseStudy::factory()->create();
    $letter = numberedLetterOf(9, $study);
    $reader = Corr::user();

    $this->actingAs(disbursedDeleter())->delete(route('case-studies.destroy', $study))->assertRedirect();

    expect(Correspondence::query()->find($letter->id))->not->toBeNull();
    $this->actingAs($reader)->get(route('correspondences.index'))->assertOk();
    $this->actingAs($reader)->get(route('correspondences.pdf', $letter->id))->assertOk();
});
