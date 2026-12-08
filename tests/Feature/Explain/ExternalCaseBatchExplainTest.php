<?php

use App\Enums\ExternalCaseStatus;
use App\Models\Governorate;
use App\Models\User;
use App\Repositories\Contracts\ExternalCaseBatchRepository;
use App\Repositories\Contracts\ExternalCaseRepository;
use App\Services\ExternalCases\ExternalCaseBatchFilters;
use Illuminate\Contracts\Database\Query\Builder as BuilderContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Support\ExplainAssertions;
use Tests\Support\FakeNationalId;

uses(RefreshDatabase::class, ExplainAssertions::class);

// The queries of the batch feature on tables big enough for the optimizer to prefer the indexes.
beforeEach(function () {
    $governorates = Governorate::factory()->count(40)->create()->pluck('id')->all();
    $now = now()->toDateTimeString();
    $persons = [];

    for ($i = 1; $i <= 300; $i++) {
        $persons[] = [
            'national_id' => FakeNationalId::withChecksum(), 'id_status' => 'valid', 'full_name' => "اسم تجريبي {$i}",
            'search_name' => "اسم تجريبي {$i}", 'governorate_id' => $governorates[$i % 5], 'created_at' => $now, 'updated_at' => $now,
        ];
    }
    DB::table('external_persons')->insert($persons);
    $personIds = DB::table('external_persons')->orderBy('id')->pluck('id')->all();

    $batches = [];
    for ($b = 1; $b <= 3000; $b++) {
        $batches[] = ['batch_number' => $b, 'batch_year' => 2000 + ($b % 20), 'governorate_id' => $governorates[$b % 40], 'created_at' => $now, 'updated_at' => $now];
    }
    DB::table('external_case_batches')->insert($batches);
    $batchIds = DB::table('external_case_batches')->orderBy('id')->pluck('id')->all();

    $statuses = [ExternalCaseStatus::GovernorateApproved->value, ExternalCaseStatus::InBatch->value, ExternalCaseStatus::PendingGovernorate->value];
    foreach (array_chunk(range(1, 6000), 1000) as $chunk) {
        DB::table('external_cases')->insert(array_map(function (int $i) use ($personIds, $governorates, $statuses, $batchIds, $now): array {
            $status = $statuses[$i % 3];

            return [
                'external_person_id' => $personIds[$i % 300], 'governorate_id' => $governorates[$i % 5], 'outgoing_number' => $i, 'outgoing_year' => 2026,
                'letter_date' => now()->subDays($i % 400)->toDateString(), 'person_snapshot' => '{}', 'family_size' => 5, 'housing_type' => 'owned',
                'case_description' => 'x', 'status' => $status, 'batch_id' => $status === 'in_batch' ? $batchIds[$i % 3000] : null,
                'amount' => 10, 'currency' => $i % 2 ? 'USD' : 'ILS', 'created_at' => $now, 'updated_at' => $now,
            ];
        }, $chunk));
    }
    DB::statement('ANALYZE TABLE external_cases, external_persons, external_case_batches');

    $this->governorateId = $governorates[0];
    $this->batchId = $batchIds[10];
    Permission::findOrCreate('external_cases.all_governorates', 'web');
    $this->scoped = User::factory()->create(['governorate_id' => $this->governorateId]);
    $this->everything = User::factory()->create()->givePermissionTo('external_cases.all_governorates');
});

/** The list is ordered by id, which each index serving it carries, so no plan row may sort. */
function assertNoFilesortOf(BuilderContract $query): void
{
    foreach (DB::select('EXPLAIN '.$query->toSql(), $query->getBindings()) as $row) {
        expect((string) ($row->Extra ?? ''))->not->toContain('filesort');
    }
}

/**
 * Runs the callback and EXPLAINs every SELECT it issued, so the plan is the one the repository really sends.
 *
 * @return list<array{query: string, bindings: array<int, mixed>}>
 */
function capturedSelects(Closure $run): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    DB::transaction($run);
    DB::disableQueryLog();

    return array_values(array_filter(
        DB::getQueryLog(),
        fn (array $entry): bool => str_starts_with(strtolower(ltrim($entry['query'])), 'select') && str_contains($entry['query'], 'external_case'),
    ));
}

it('serves the approved-and-unbatched candidates of a governorate through the governorate-status-created index', function () {
    $selects = capturedSelects(fn () => app(ExternalCaseRepository::class)->approvedUnbatched($this->governorateId, 50));

    expect($selects)->not->toBeEmpty();
    foreach ($selects as $entry) {
        $this->assertNoFullScan($entry['query'], $entry['bindings']);
        $this->assertUsesIndex($entry['query'], 'idx_external_cases_gov_status_created', $entry['bindings']);
    }
});

it('locks the chosen requests through the primary key', function () {
    $ids = DB::table('external_cases')->where('governorate_id', $this->governorateId)->limit(20)->pluck('id')->all();

    $selects = capturedSelects(fn () => app(ExternalCaseRepository::class)->lockApprovedUnbatched($ids, $this->governorateId));

    expect($selects)->toHaveCount(1);
    $this->assertAccessPath($selects[0]['query'], 'external_cases', 'PRIMARY', ['range'], $selects[0]['bindings']);
});

it('reads the requests of a batch through the batch index', function () {
    $selects = capturedSelects(fn () => app(ExternalCaseRepository::class)->ofBatch($this->batchId));

    $this->assertAccessPath($selects[0]['query'], 'external_cases', 'idx_external_cases_batch', ['ref'], $selects[0]['bindings']);
});

it('groups the totals of a page of batches through the batch index', function () {
    $ids = DB::table('external_case_batches')->limit(50)->pluck('id')->all();

    $selects = capturedSelects(fn () => app(ExternalCaseRepository::class)->totalsForBatches($ids));

    $this->assertAccessPath($selects[0]['query'], 'external_cases', 'idx_external_cases_batch', ['range'], $selects[0]['bindings']);
});

it('checks whether a person has requests through the person index', function () {
    $personId = DB::table('external_persons')->value('id');

    $selects = capturedSelects(fn () => app(ExternalCaseRepository::class)->existsForPerson($personId));

    $this->assertAccessPath($selects[0]['query'], 'external_cases', 'idx_external_cases_person_status', ['ref'], $selects[0]['bindings']);
});

it('serves the batches list of a governorate newest first by id through the governorate-id index, with no filesort', function () {
    $query = app(ExternalCaseBatchRepository::class)->query(new ExternalCaseBatchFilters, $this->scoped);

    $this->assertAccessPath($query, 'external_case_batches', 'idx_external_case_batches_gov_id', ['ref']);
    assertNoFilesortOf($query);
});

it('reads the newest batches of everything in id order without a full scan', function () {
    $query = app(ExternalCaseBatchRepository::class)->query(new ExternalCaseBatchFilters, $this->everything)->limit(50);

    $this->assertNoFullScan($query);
    $this->assertUsesIndex($query, 'PRIMARY');
    assertNoFilesortOf($query);
});

it('serves a number and year through the unique key and a year alone through the year index', function () {
    $repository = app(ExternalCaseBatchRepository::class);

    $this->assertAccessPath($repository->query(new ExternalCaseBatchFilters(batchNumber: 27, batchYear: 2007), $this->everything), 'external_case_batches', 'uq_external_case_batches_number_year', ['const']);
    $byYear = $repository->query(new ExternalCaseBatchFilters(batchYear: 2005), $this->everything);
    $this->assertAccessPath($byYear, 'external_case_batches', 'idx_external_case_batches_year', ['ref']);
    assertNoFilesortOf($byYear);
});

it('finds a batch by its primary key', function () {
    $selects = capturedSelects(fn () => app(ExternalCaseBatchRepository::class)->find($this->batchId));

    $this->assertAccessPath($selects[0]['query'], 'external_case_batches', 'PRIMARY', ['const'], $selects[0]['bindings']);
});
