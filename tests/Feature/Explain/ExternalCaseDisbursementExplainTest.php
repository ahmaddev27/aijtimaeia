<?php

use App\Enums\ExternalCaseStatus;
use App\Models\Governorate;
use App\Models\User;
use App\Repositories\Contracts\DashboardStatsRepository;
use App\Repositories\Contracts\ExternalCaseListRepository;
use App\Repositories\Contracts\ExternalCaseRepository;
use App\Services\ExternalCases\ExternalCaseListFilters;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Assert;
use Spatie\Permission\Models\Permission;
use Tests\Support\ExplainAssertions;

uses(RefreshDatabase::class, ExplainAssertions::class);

// The queries of the humanitarian approval screen, export and dashboard on tables big enough for the optimizer to
// prefer the indexes.
beforeEach(function () {
    $governorates = Governorate::factory()->count(5)->create()->pluck('id')->all();
    $now = now()->toDateTimeString();
    $persons = [];

    for ($i = 1; $i <= 300; $i++) {
        $persons[] = [
            'national_id' => (string) (800000000 + $i), 'id_status' => 'valid', 'full_name' => "اسم تجريبي {$i}", // @fake-pii
            'search_name' => "اسم تجريبي {$i}", 'governorate_id' => $governorates[$i % 5], 'created_at' => $now, 'updated_at' => $now,
        ];
    }
    DB::table('external_persons')->insert($persons);
    $personIds = DB::table('external_persons')->orderBy('id')->pluck('id')->all();

    $statuses = ['pending_governorate', 'governorate_approved', 'governorate_declined', 'in_batch', 'disbursed', 'rejected'];
    foreach (array_chunk(range(1, 6000), 1000) as $chunk) {
        DB::table('external_cases')->insert(array_map(function (int $i) use ($personIds, $governorates, $statuses, $now): array {
            $status = $statuses[$i % 6];
            $moment = now()->subDays($i % 365)->toDateTimeString();

            return [
                'external_person_id' => $personIds[$i % 300], 'governorate_id' => $governorates[$i % 5], 'outgoing_number' => $i, 'outgoing_year' => 2026,
                'letter_date' => now()->subDays($i % 400)->toDateString(), 'person_snapshot' => '{}', 'family_size' => 5, 'housing_type' => 'owned',
                'case_description' => 'x', 'status' => $status, 'batch_id' => null, 'amount' => 10, 'currency' => $i % 2 ? 'USD' : 'ILS',
                'disbursed_at' => $status === 'disbursed' ? $moment : null, 'rejected_at' => $status === 'rejected' ? $moment : null,
                'created_at' => $now, 'updated_at' => $now,
            ];
        }, $chunk));
    }
    DB::statement('ANALYZE TABLE external_cases, external_persons');

    $this->governorateId = $governorates[0];
    Permission::findOrCreate('external_cases.all_governorates', 'web');
    $this->scoped = User::factory()->create(['governorate_id' => $this->governorateId]);
    $this->everything = User::factory()->create()->givePermissionTo('external_cases.all_governorates');
});

/**
 * Runs the callback and returns every SELECT it sent against external_cases itself, so the plan is the real one.
 *
 * @return list<array{query: string, bindings: array<int, mixed>}>
 */
function disbursementSelects(Closure $run): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    DB::transaction($run);
    DB::disableQueryLog();

    return array_values(array_filter(
        DB::getQueryLog(),
        fn (array $entry): bool => str_starts_with(strtolower(ltrim($entry['query'])), 'select') && str_contains($entry['query'], 'from `external_cases`'),
    ));
}

it('finds a case by its outgoing number through the unique index, scoped or not', function (string $who) {
    $user = $this->{$who};

    $selects = disbursementSelects(fn () => app(ExternalCaseRepository::class)->findVisibleByOutgoingNumber($user, 3000, 2026));

    expect($selects)->toHaveCount(1);
    $this->assertAccessPath($selects[0]['query'], 'external_cases', 'uq_external_cases_outgoing', ['const', 'ref'], $selects[0]['bindings']);
})->with(['scoped', 'everything']);

it('loads the card case and locks the row through the primary key', function () {
    $id = DB::table('external_cases')->where('governorate_id', $this->governorateId)->value('id');

    $card = disbursementSelects(fn () => app(ExternalCaseRepository::class)->findForDisbursement($id));
    $lock = disbursementSelects(fn () => app(ExternalCaseRepository::class)->lockById($id));

    expect($card)->toHaveCount(1)->and($lock)->toHaveCount(1);
    $this->assertAccessPath($card[0]['query'], 'external_cases', 'PRIMARY', ['const'], $card[0]['bindings']);
    $this->assertAccessPath($lock[0]['query'], 'external_cases', 'PRIMARY', ['const'], $lock[0]['bindings']);
});

it('streams the export in id order without a full scan, with a filter and without', function (string $who, ?string $status) {
    $filters = new ExternalCaseListFilters(status: $status === null ? null : ExternalCaseStatus::from($status));

    $query = app(ExternalCaseListRepository::class)->exportQuery($filters, $this->{$who})->orderByDesc('id')->limit(1000);

    $this->assertNoFullScan($query);
})->with([
    'scoped, no filter' => ['scoped', null],
    'scoped, status' => ['scoped', 'disbursed'],
    'everything, status' => ['everything', 'in_batch'],
]);

it('counts the cases per stage through the status index', function () {
    $selects = disbursementSelects(fn () => app(DashboardStatsRepository::class)->externalCaseStatusCounts());

    $this->assertNoFullScan($selects[0]['query'], $selects[0]['bindings']);
    $this->assertUsesIndex($selects[0]['query'], 'idx_external_cases_status_letter_date', $selects[0]['bindings']);
});

it('serves the month totals of disbursed and rejected cases through their moment indexes', function () {
    $from = CarbonImmutable::now()->subDays(30);
    $disbursed = disbursementSelects(fn () => app(DashboardStatsRepository::class)->externalDisbursedTotalsByCurrency($from, $from->addMonth()));
    $rejected = disbursementSelects(fn () => app(DashboardStatsRepository::class)->externalRejectedCount($from, $from->addMonth()));

    foreach ([$disbursed, $rejected] as $selects) {
        $this->assertNoFullScan($selects[0]['query'], $selects[0]['bindings']);
    }
    $this->assertUsesIndex($disbursed[0]['query'], 'idx_external_cases_disbursed_at', $disbursed[0]['bindings']);
    $this->assertUsesIndex($rejected[0]['query'], 'idx_external_cases_rejected_at', $rejected[0]['bindings']);
});

it('has the two outcome indexes', function () {
    $indexes = collect(DB::select('SHOW INDEX FROM external_cases'))->pluck('Key_name')->all();

    Assert::assertContains('idx_external_cases_disbursed_at', $indexes);
    Assert::assertContains('idx_external_cases_rejected_at', $indexes);
});
