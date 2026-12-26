<?php

use App\Models\Governorate;
use App\Repositories\Contracts\SheetCheckRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExplainAssertions;

uses(RefreshDatabase::class, ExplainAssertions::class);

// The queries of the sheet check, on tables big enough for the optimizer to prefer the indexes; one record in a hundred is paid.
beforeEach(function () {
    $governorateId = Governorate::factory()->create()->id;
    $now = now()->toDateTimeString();
    $people = fn (int $from): array => array_map(fn (int $i): array => [
        'national_id' => (string) ($from + $i), 'id_status' => 'valid', 'full_name' => "اسم تجريبي {$i}", // @fake-pii
        'search_name' => "اسم تجريبي {$i}", 'created_at' => $now, 'updated_at' => $now,
    ], range(1, 3000));
    foreach (array_chunk($people(600000000), 1000) as $chunk) { // @fake-pii
        DB::table('persons')->insert(array_map(fn (array $row): array => [...$row, 'source' => 'import'], $chunk));
    }
    foreach (array_chunk($people(700000000), 1000) as $chunk) { // @fake-pii
        DB::table('external_persons')->insert(array_map(fn (array $row): array => [...$row, 'governorate_id' => $governorateId], $chunk));
    }

    $this->personIds = DB::table('persons')->orderBy('id')->limit(3000)->pluck('id')->all();
    $this->externalIds = DB::table('external_persons')->orderBy('id')->limit(3000)->pluck('id')->all();
    $record = fn (int $i): array => [
        'outgoing_number' => $i + 1, 'outgoing_year' => 2026, 'letter_date' => now()->toDateString(), 'person_snapshot' => '{}',
        'family_size' => 5, 'housing_type' => 'owned', 'case_description' => 'x', 'created_at' => $now, 'updated_at' => $now,
    ];
    foreach (array_chunk(range(0, 2999), 1000) as $chunk) {
        DB::table('case_studies')->insert(array_map(fn (int $i): array => [
            ...$record($i), 'person_id' => $this->personIds[$i], 'status' => $i % 100 === 0 ? 'disbursed' : 'pending',
        ], $chunk));
        DB::table('external_cases')->insert(array_map(fn (int $i): array => [
            ...$record($i), 'external_person_id' => $this->externalIds[$i], 'governorate_id' => $governorateId,
            'status' => $i % 100 === 0 ? 'disbursed' : 'in_batch',
        ], $chunk));
    }
    DB::statement('ANALYZE TABLE persons, external_persons, case_studies, external_cases');

    $this->repository = app(SheetCheckRepository::class);
});

it('serves every read of the sheet check through an index', function (Closure $read, string $table, string $index, array $types) {
    $sent = $this->sentQueries(fn () => $read($this->repository, $this));

    expect($sent)->toHaveCount(1);
    $this->assertAccessPath($sent[0]['query'], $table, $index, $types, $sent[0]['bindings']);
})->with([
    'a step over the registry' => [fn ($repository) => $repository->registryNames(10, 500), 'persons', 'PRIMARY', ['range']],
    'a step over the humanitarian people' => [fn ($repository) => $repository->externalNames(10, 500), 'external_persons', 'PRIMARY', ['range']],
    'people by ID' => [
        fn ($repository) => $repository->personsByNationalIds(['600000001', '600000002', '600000003']), // @fake-pii
        'persons', 'uq_persons_national_id', ['range'],
    ],
    'people by key' => [
        fn ($repository, $test) => $repository->personsByIds(array_slice($test->personIds, 0, 3)),
        'persons', 'PRIMARY', ['range'],
    ],
    'humanitarian people by ID' => [
        fn ($repository) => $repository->externalPersonsByNationalIds(['700000001', '700000002', '700000003']), // @fake-pii
        'external_persons', 'uq_external_persons_national_id', ['range'],
    ],
    'humanitarian people by key' => [
        fn ($repository, $test) => $repository->externalPersonsByIds(array_slice($test->externalIds, 0, 3)),
        'external_persons', 'PRIMARY', ['range'],
    ],
    'the studies of people' => [
        fn ($repository, $test) => $repository->studiesOf(array_slice($test->personIds, 0, 3)),
        'case_studies', 'idx_case_studies_person_status', ['range', 'ref'],
    ],
    'the cases of humanitarian people' => [
        fn ($repository, $test) => $repository->externalCasesOf(array_slice($test->externalIds, 0, 3)),
        'external_cases', 'idx_external_cases_person_status', ['range', 'ref'],
    ],
    'the paid studies' => [fn ($repository) => $repository->paidStudies(), 'case_studies', 'idx_case_studies_status_created', ['ref']],
    'the paid cases' => [fn ($repository) => $repository->paidExternalCases(), 'external_cases', 'idx_external_cases_status_letter_date', ['ref']],
]);
