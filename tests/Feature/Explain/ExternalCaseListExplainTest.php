<?php

use App\Enums\ExternalCaseStatus;
use App\Enums\ListDateBasis;
use App\Models\Governorate;
use App\Models\User;
use App\Repositories\Contracts\ExternalCaseListRepository;
use App\Services\ExternalCases\ExternalCaseListFilters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Support\ExplainAssertions;

uses(RefreshDatabase::class, ExplainAssertions::class);

// The queries of the external-cases list on a table big enough for the optimizer to prefer the indexes.
beforeEach(function () {
    $governorates = Governorate::factory()->count(5)->create()->pluck('id')->all();
    $now = now()->toDateTimeString();
    $persons = [];

    for ($i = 1; $i <= 300; $i++) {
        $persons[] = [
            'national_id' => (string) (700000000 + $i), 'id_status' => 'valid', 'full_name' => "اسم تجريبي {$i}", // @fake-pii
            'search_name' => "اسم تجريبي {$i}", 'governorate_id' => $governorates[$i % 5], 'created_at' => $now, 'updated_at' => $now,
        ];
    }
    DB::table('external_persons')->insert($persons);
    $personIds = DB::table('external_persons')->orderBy('id')->pluck('id')->all();

    $statuses = array_map(fn (ExternalCaseStatus $s): string => $s->value, ExternalCaseStatus::cases());
    // The decision instants are spread over the last 60 days, so a period relative to now() matches real rows.
    $decided = fn (int $i, string $status): ?string => $statuses[$i % count($statuses)] === $status ? now()->subDays($i % 60)->toDateTimeString() : null;
    foreach (array_chunk(range(1, 6000), 1000) as $chunk) {
        DB::table('external_cases')->insert(array_map(fn (int $i): array => [
            'external_person_id' => $personIds[$i % 300], 'governorate_id' => $governorates[$i % 5], 'outgoing_number' => $i, 'outgoing_year' => 2026,
            'letter_date' => now()->subDays($i % 400)->toDateString(), 'person_snapshot' => '{}', 'family_size' => 5, 'housing_type' => 'owned',
            'case_description' => 'x', 'status' => $statuses[$i % count($statuses)], 'created_at' => $now, 'updated_at' => $now,
            'disbursed_at' => $decided($i, 'disbursed'), 'rejected_at' => $decided($i, 'rejected'),
        ], $chunk));
    }
    DB::statement('ANALYZE TABLE external_cases, external_persons');

    $this->governorateId = $governorates[0];
    $this->repository = app(ExternalCaseListRepository::class);
    foreach (['external_cases.view', 'external_cases.all_governorates'] as $name) {
        Permission::findOrCreate($name, 'web');
    }
    $this->scoped = User::factory()->create(['governorate_id' => $this->governorateId]);
    $this->scoped->givePermissionTo(Permission::findOrCreate('external_cases.view', 'web'));
    $this->everything = User::factory()->create()->givePermissionTo(['external_cases.view', 'external_cases.all_governorates']);
});

it('serves a scoped list without a full scan', function () {
    $this->assertNoFullScan($this->repository->query(new ExternalCaseListFilters, $this->scoped));
    $this->assertNoFullScan($this->repository->query(new ExternalCaseListFilters(status: ExternalCaseStatus::Disbursed), $this->scoped));
});

it('serves an outgoing number through its unique key', function () {
    $filters = new ExternalCaseListFilters(outgoingNumber: 77, outgoingYear: 2026);

    $this->assertAccessPath($this->repository->query($filters, $this->everything), 'external_cases', 'uq_external_cases_outgoing', ['const']);
});

it('serves a stage filter without a governorate through the status index', function () {
    $filters = new ExternalCaseListFilters(status: ExternalCaseStatus::Disbursed);

    $this->assertAccessPath($this->repository->query($filters, $this->everything), 'external_cases', 'idx_external_cases_status_letter_date', ['ref']);
});

it('serves a period without a governorate through the letter-date index', function () {
    $filters = new ExternalCaseListFilters(dateFrom: now()->subDays(5)->toDateString(), dateTo: now()->toDateString());

    $this->assertAccessPath($this->repository->query($filters, $this->everything), 'external_cases', 'idx_external_cases_letter_date', ['range']);
});

it('reads the first page of everything in letter-date order without a full scan', function () {
    $query = $this->repository->query(new ExternalCaseListFilters, $this->everything)->limit(50);

    $this->assertUsesIndex($query, 'idx_external_cases_letter_date');
});

it('looks a national id up through the unique key and the request through its person index', function () {
    $nationalId = DB::table('external_persons')->value('national_id');
    $query = $this->repository->query(new ExternalCaseListFilters(search: (string) $nationalId), $this->everything);

    $this->assertNoFullScan($query);
    $this->assertUsesIndex($query, 'uq_external_persons_national_id');
});

it('serves a period on the disbursement or rejection instant through the index of its own column', function (ListDateBasis $basis, string $index) {
    $period = ['dateFrom' => now()->subDays(10)->toDateString(), 'dateTo' => now()->subDays(5)->toDateString(), 'dateBasis' => $basis];
    $filters = new ExternalCaseListFilters(...$period);
    // The dashboard link adds the status next to the basis.
    $withStatus = new ExternalCaseListFilters(...[...$period, 'status' => $basis === ListDateBasis::DisbursedAt ? ExternalCaseStatus::Disbursed : ExternalCaseStatus::Rejected]);

    $this->assertUsesIndex($this->repository->query($filters, $this->everything), $index);
    $this->assertNoFullScan($this->repository->query($filters, $this->scoped));
    $this->assertNoFullScan($this->repository->query($withStatus, $this->everything));
    $this->assertNoFullScan($this->repository->query($withStatus, $this->scoped));
})->with([
    'disbursed' => [ListDateBasis::DisbursedAt, 'idx_external_cases_disbursed_at'],
    'rejected' => [ListDateBasis::RejectedAt, 'idx_external_cases_rejected_at'],
]);
