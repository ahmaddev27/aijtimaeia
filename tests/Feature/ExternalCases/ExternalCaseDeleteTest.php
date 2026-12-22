<?php

use App\Enums\AuditLogName;
use App\Enums\CorrespondenceKind;
use App\Enums\Currency;
use App\Enums\ExternalCaseStatus;
use App\Models\Correspondence;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\Governorate;
use App\Services\ExternalCases\ExternalCaseDeletionService;
use App\Services\Reports\DashboardStatsCalculator;
use Illuminate\Auth\Access\AuthorizationException;
use App\Services\Budgets\BudgetMonth;
use App\Services\Budgets\BudgetPeriod;
use App\Services\Budgets\BudgetReportService;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\BudgetTestKit as Kit;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    FakeViteManifest::install();
    $this->alpha = Governorate::factory()->create();
    $this->clerk = Ext::user(['external_cases.view', 'external_cases.delete'], $this->alpha);
});

afterEach(fn () => FakeViteManifest::remove());

function deletableCase(Governorate $governorate, ExternalCaseStatus $status, array $state = []): ExternalCase
{
    return ExternalCase::factory()->status($status)->create([
        'governorate_id' => $governorate->id, 'amount' => '120.00', 'currency' => Currency::Ils, ...$state,
    ]);
}

function batchOf(Governorate $governorate, ExternalCaseStatus ...$statuses): array
{
    $batch = ExternalCaseBatch::factory()->create(['governorate_id' => $governorate->id]);

    return [$batch, array_map(fn (ExternalCaseStatus $status): ExternalCase => deletableCase($governorate, $status, [
        'batch_id' => $batch->id, 'disbursed_at' => $status === ExternalCaseStatus::Disbursed ? '2026-03-10 09:00:00' : null,
    ]), $statuses)];
}

function externalLetterOf(int $number, ExternalCase ...$cases): Correspondence
{
    $letter = Correspondence::query()->create([
        'kind' => count($cases) > 1 ? CorrespondenceKind::Group : CorrespondenceKind::Individual,
        'outgoing_number' => $number, 'outgoing_year' => 2026, 'letter_date' => '2026-03-12',
        'governorate_id' => $cases[0]->governorate_id, 'governorate_name' => 'محافظة تجريبية', 'currency' => Currency::Ils,
        'total_amount' => '120.00', 'studies_count' => count($cases), 'recipient_name' => 'مستلم', 'signatory_name' => 'موقّع',
    ]);
    DB::table('correspondence_external_cases')->insert(array_map(fn (ExternalCase $case): array => [
        'correspondence_id' => $letter->id, 'external_case_id' => $case->id, 'amount' => '120.00', 'currency' => 'ILS',
        'full_name' => 'اسم تجريبي', 'national_id' => 'x',
    ], $cases));

    return $letter;
}

it('deletes a case in any status and audits it, bumping the data version', function (ExternalCaseStatus $status) {
    $case = deletableCase($this->alpha, $status, ['disbursed_at' => $status === ExternalCaseStatus::Disbursed ? '2026-03-10 09:00:00' : null]);
    $before = DataVersion::current();

    $this->actingAs($this->clerk)->delete(route('external-cases.destroy', $case), ['reason' => 'ظرف خاص'])
        ->assertSessionHasNoErrors()->assertRedirect(route('external-cases.index'));

    $entry = Activity::query()->where('log_name', AuditLogName::ExternalCase->value)->where('event', 'deleted')->sole();
    expect(ExternalCase::query()->find($case->id))->toBeNull()
        ->and(ExternalCase::withTrashed()->find($case->id)?->deleted_at)->not->toBeNull()
        ->and(DataVersion::current())->toBeGreaterThan($before)
        ->and($entry->subject_id)->toBe($case->id)
        ->and($entry->properties['status'])->toBe($status->value)
        ->and($entry->properties['amount'])->toBe('120.00')
        ->and($entry->properties['currency'])->toBe('ILS')
        ->and($entry->properties['reason'])->toBe('ظرف خاص');
})->with([
    'approved' => ExternalCaseStatus::GovernorateApproved,
    'in a batch' => ExternalCaseStatus::InBatch,
    'disbursed' => ExternalCaseStatus::Disbursed,
    'rejected' => ExternalCaseStatus::Rejected,
]);

it('asks for a reason of a disbursed case only', function () {
    $disbursed = deletableCase($this->alpha, ExternalCaseStatus::Disbursed, ['disbursed_at' => '2026-03-10 09:00:00']);
    $approved = deletableCase($this->alpha, ExternalCaseStatus::GovernorateApproved);
    $this->actingAs($this->clerk);

    $this->delete(route('external-cases.destroy', $disbursed), ['reason' => '   '])
        ->assertSessionHasErrors(['reason' => __('external_cases.delete.reason_required')]);
    $this->delete(route('external-cases.destroy', $disbursed), ['reason' => str_repeat('س', 501)])->assertSessionHasErrors('reason');
    expect($disbursed->fresh()->trashed())->toBeFalse();

    $this->delete(route('external-cases.destroy', $approved))->assertSessionHasNoErrors();
    expect($approved->fresh()->trashed())->toBeTrue()
        ->and(Activity::query()->where('event', 'deleted')->sole()->properties->has('reason'))->toBeFalse();
});

it('gives the amount back in the month it was disbursed, from the budget report', function (string $kind) {
    Kit::seedFunds();
    $line = $kind === 'fund' ? Kit::fundLine(Kit::CENTRAL) : Kit::governorateLine($this->alpha->id);
    $fundId = $kind === 'fund' ? Kit::fund(Kit::CENTRAL)->id : null;
    Kit::monthly($line, Currency::Ils, '1000.00', '2026-03');
    Kit::monthly($line, Currency::Ils, '1000.00', '2026-04');
    Kit::external($this->alpha->id, Currency::Ils, '100.00', '2026-03-10 09:00:00', $fundId);
    $refused = Kit::external($this->alpha->id, Currency::Ils, '250.00', '2026-03-12 09:00:00', $fundId);
    $row = fn (int $month): array => collect(app(BudgetReportService::class)->report(new BudgetPeriod(new BudgetMonth(2026, $month), Currency::Ils))['rows'])->firstWhere('key', $line->key());

    expect($row(3)['spent'])->toBe('350.00')->and($row(4)['carried'])->toBe('650.00');

    $this->actingAs($this->clerk)->delete(route('external-cases.destroy', $refused), ['reason' => 'رفض الصرف'])->assertSessionHasNoErrors();

    expect($row(3)['spent'])->toBe('100.00')
        ->and($row(3)['remaining'])->toBe('900.00')
        ->and($row(4)['carried'])->toBe('900.00');

    $entry = Activity::query()->where('event', 'deleted')->sole();
    expect($entry->properties['budget_fund_id'] ?? null)->toBe($fundId)
        ->and($entry->properties['budget_governorate_id'] ?? null)->toBe($kind === 'fund' ? null : $this->alpha->id);
})->with(['governorate' => ['governorate'], 'fund' => ['fund']]);

it('lets a case leave its batch, which keeps its number and its other cases', function () {
    [$batch, [$gone, $stays]] = batchOf($this->alpha, ExternalCaseStatus::InBatch, ExternalCaseStatus::InBatch);

    $this->actingAs($this->clerk)->delete(route('external-cases.destroy', $gone))->assertSessionHasNoErrors();

    expect(ExternalCaseBatch::query()->find($batch->id)?->batch_number)->toBe($batch->batch_number)
        ->and(ExternalCase::query()->where('batch_id', $batch->id)->pluck('id')->all())->toBe([$stays->id])
        ->and(ExternalCase::withTrashed()->find($gone->id)->batch_id)->toBeNull();

    $facts = Activity::query()->where('event', 'deleted')->sole()->properties;
    expect($facts['batch'])->toStartWith($batch->batch_number.'/'.$batch->batch_year.' (')
        ->and($facts['batch_deleted'])->toBeFalse();
});

it('deletes the batch with its last case and keeps its number reserved', function () {
    [$batch, [$last]] = batchOf($this->alpha, ExternalCaseStatus::Disbursed);

    $this->actingAs($this->clerk)->delete(route('external-cases.destroy', $last), ['reason' => 'خطأ إدخال'])->assertSessionHasNoErrors();

    expect(ExternalCaseBatch::query()->find($batch->id))->toBeNull()
        ->and(Activity::query()->where('event', 'deleted')->sole()->properties['batch_deleted'])->toBeTrue();
});

it('deletes the letter of a disbursed case with it, and refuses a letter that holds other cases', function () {
    $case = deletableCase($this->alpha, ExternalCaseStatus::Disbursed, ['disbursed_at' => '2026-03-10 09:00:00']);
    $other = deletableCase($this->alpha, ExternalCaseStatus::Disbursed, ['disbursed_at' => '2026-03-10 09:00:00']);
    $letter = externalLetterOf(31, $case);
    $shared = externalLetterOf(32, $other, $case);
    $this->actingAs($this->clerk);

    $this->delete(route('external-cases.destroy', $case), ['reason' => 'x'])
        ->assertSessionHasErrors(['status' => __('external_cases.delete.letter_shared', ['number' => '32/2026'])]);
    expect($case->fresh()->trashed())->toBeFalse()->and(Correspondence::query()->count())->toBe(2);

    DB::table('correspondence_external_cases')->where('correspondence_id', $shared->id)->where('external_case_id', $case->id)->delete();
    $this->delete(route('external-cases.destroy', $case), ['reason' => 'x'])->assertSessionHasNoErrors();

    expect(Correspondence::query()->find($letter->id))->toBeNull()
        ->and(Correspondence::query()->find($shared->id))->not->toBeNull()
        ->and(Activity::query()->where('event', 'deleted')->sole()->properties['letters'])->toHaveCount(1);
});

it('answers 403 without the permission or for another governorate, and 404 to a second delete', function () {
    $case = deletableCase($this->alpha, ExternalCaseStatus::Disbursed, ['disbursed_at' => '2026-03-10 09:00:00']);
    $north = Governorate::factory()->create();
    $blind = Ext::user(['external_cases.view'], $this->alpha);
    $foreign = Ext::user(['external_cases.view', 'external_cases.delete'], $north);

    $this->actingAs($blind)->delete(route('external-cases.destroy', $case), ['reason' => 'x'])->assertForbidden();
    $this->actingAs($foreign)->delete(route('external-cases.destroy', $case), ['reason' => 'x'])->assertForbidden();
    expect($case->fresh()->trashed())->toBeFalse();

    $this->actingAs($this->clerk)->delete(route('external-cases.destroy', $case), ['reason' => 'x'])->assertSessionHasNoErrors();
    $this->delete(route('external-cases.destroy', $case), ['reason' => 'x'])->assertNotFound();
    expect(Activity::query()->where('event', 'deleted')->count())->toBe(1);
});

it('offers the delete on the case page and the list for every status', function (ExternalCaseStatus $status) {
    $case = deletableCase($this->alpha, $status);
    $this->actingAs($this->clerk);

    $this->get(route('external-cases.show', $case))->assertOk()->assertInertia(fn ($page) => $page->where('can.delete', true));
    $this->get(route('external-cases.index'))->assertOk()->assertInertia(fn ($page) => $page->where('can.delete', true));
})->with([ExternalCaseStatus::GovernorateApproved, ExternalCaseStatus::InBatch, ExternalCaseStatus::Disbursed, ExternalCaseStatus::Rejected]);

it('needs the permission to revert a disbursement as well to delete a disbursed case, but not any other', function () {
    $paid = deletableCase($this->alpha, ExternalCaseStatus::Disbursed, ['disbursed_at' => '2026-03-10 09:00:00']);
    $new = deletableCase($this->alpha, ExternalCaseStatus::GovernorateApproved);
    [, [$batched]] = batchOf($this->alpha, ExternalCaseStatus::InBatch);
    $reverter = Ext::user(['external_cases.view', 'external_cases.delete', 'disbursements.revert'], $this->alpha);

    $this->actingAs($this->clerk)->delete(route('external-cases.destroy', $paid), ['reason' => 'x'])->assertForbidden();
    expect($paid->fresh()->trashed())->toBeFalse();

    $this->delete(route('external-cases.destroy', $new))->assertSessionHasNoErrors();
    $this->delete(route('external-cases.destroy', $batched))->assertSessionHasNoErrors();
    expect($new->fresh()->trashed())->toBeTrue()->and($batched->fresh()->trashed())->toBeTrue();

    $this->actingAs($reverter)->delete(route('external-cases.destroy', $paid), ['reason' => 'x'])->assertSessionHasNoErrors();
    expect($paid->fresh()->trashed())->toBeTrue();
});

it('checks the revert permission again on the locked row, for a case disbursed after the page loaded', function () {
    $case = deletableCase($this->alpha, ExternalCaseStatus::GovernorateApproved);
    $case->update(['status' => ExternalCaseStatus::Disbursed, 'disbursed_at' => '2026-03-10 09:00:00']);

    expect(fn () => app(ExternalCaseDeletionService::class)->delete($case->id, $this->clerk, 'x'))->toThrow(AuthorizationException::class);
    expect($case->fresh()->trashed())->toBeFalse()->and(Activity::query()->where('event', 'deleted')->count())->toBe(0);
});

it('tells the list whether a disbursed case may be deleted, with the note for the icon', function () {
    $reverter = Ext::user(['external_cases.view', 'external_cases.delete', 'disbursements.revert'], $this->alpha);

    $this->actingAs($this->clerk)->get(route('external-cases.index'))->assertInertia(fn ($page) => $page
        ->where('can.delete_disbursed', false)
        ->where('send_notes.delete_needs_revert', __('external_cases.errors.delete_needs_revert')));
    $this->actingAs($reverter)->get(route('external-cases.index'))->assertInertia(fn ($page) => $page->where('can.delete_disbursed', true));

    $paid = deletableCase($this->alpha, ExternalCaseStatus::Disbursed, ['disbursed_at' => '2026-03-10 09:00:00']);
    $this->actingAs($this->clerk)->get(route('external-cases.show', $paid))->assertInertia(fn ($page) => $page->where('can.delete', false));
    $this->actingAs($reverter)->get(route('external-cases.show', $paid))->assertInertia(fn ($page) => $page->where('can.delete', true));
});

it('drops the amount of a deleted disbursed case from the dashboard total of its month', function () {
    $this->travelTo('2026-03-15 10:00:00');
    $kept = deletableCase($this->alpha, ExternalCaseStatus::Disbursed, ['disbursed_at' => '2026-03-02 09:00:00', 'amount' => '100.00']);
    $gone = deletableCase($this->alpha, ExternalCaseStatus::Disbursed, ['disbursed_at' => '2026-03-03 09:00:00', 'amount' => '50.00']);
    $total = fn (): string => app(DashboardStatsCalculator::class)->compute()['external']['disbursed_month']['ILS'];

    expect($total())->toBe('150.00');

    $this->actingAs(Ext::user(['external_cases.view', 'external_cases.delete', 'disbursements.revert'], $this->alpha))
        ->delete(route('external-cases.destroy', $gone), ['reason' => 'خطأ'])->assertSessionHasNoErrors();
    Cache::flush();

    expect($total())->toBe('100.00')->and($kept->fresh()->trashed())->toBeFalse();
});
