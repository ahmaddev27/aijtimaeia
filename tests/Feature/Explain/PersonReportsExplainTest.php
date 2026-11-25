<?php

use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;
use App\Repositories\Contracts\PersonReportRepository;
use Illuminate\Support\Facades\DB;
use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

beforeEach(fn () => ExplainDataset::seeded());

afterAll(fn () => ExplainDataset::purge());

/**
 * Runs one repository method and returns every SQL statement it really sent, with bindings.
 *
 * @return list<array{query: string, bindings: array<int, mixed>}>
 */
function reportQueries(Closure $run): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $run(app(PersonReportRepository::class));
    DB::disableQueryLog();

    return DB::getQueryLog();
}

/** Every statement avoids a full scan, and, when named, the first (the count of everybody) reads that index. */
function assertReportPlan(object $test, array $queries, ?string $firstIndex = null): void
{
    expect($queries)->not->toBeEmpty();

    (function () use ($queries, $firstIndex): void {
        foreach ($queries as $query) {
            $this->assertNoFullScan($query['query'], $query['bindings']);
        }

        $firstIndex === null || $this->assertUsesIndex($queries[0]['query'], $firstIndex, $queries[0]['bindings']);
    })->call($test);
}

it('counts the structure from the covering index, and subtracts the soft-deleted through idx_persons_is_deleted', function () {
    $queries = reportQueries(fn ($repo) => $repo->structureCounts(null, null));

    assertReportPlan($this, $queries, 'idx_persons_structure');
    $this->assertUsesIndex($queries[1]['query'], 'idx_persons_is_deleted', $queries[1]['bindings']);
    expect($this->explainRows($queries[0]['query'], $queries[0]['bindings'])[0]->Extra)->toContain('Using index');
});

it('counts the structure of one governorate and one sector without a full scan', function () {
    assertReportPlan($this, reportQueries(fn ($repo) => $repo->structureCounts(3, null)));
    assertReportPlan($this, reportQueries(fn ($repo) => $repo->structureCounts(null, 9)));
});

it('counts the tasks through idx_persons_org_task, and through the structure index with a governorate', function () {
    assertReportPlan($this, reportQueries(fn ($repo) => $repo->taskCounts(null)), 'idx_persons_org_task');
    assertReportPlan($this, reportQueries(fn ($repo) => $repo->taskCounts(3)));
});

it('counts the lists through their flag indexes', function () {
    assertReportPlan($this, reportQueries(fn ($repo) => $repo->leadershipCount(null)), 'idx_persons_is_leadership');
    assertReportPlan($this, reportQueries(fn ($repo) => $repo->allowanceCount(null)), 'idx_persons_in_allowance');
    assertReportPlan($this, reportQueries(fn ($repo) => $repo->leadershipCount(3)));
});

it('counts the committees through idx_person_roles_committee with the people by primary key', function () {
    foreach ([[null, null], [3, null], [null, 5]] as [$governorate, $committee]) {
        $queries = reportQueries(fn ($repo) => $repo->committeeCounts($governorate, $committee));

        expect($queries)->toHaveCount(1);
        $this->assertNoFullScan($queries[0]['query'], $queries[0]['bindings']);
        $this->assertUsesIndex($queries[0]['query'], 'idx_person_roles_committee', $queries[0]['bindings']);
    }
});

it('counts the ID statuses from idx_persons_id_status', function () {
    assertReportPlan($this, reportQueries(fn ($repo) => $repo->idStatusCounts(null)), 'idx_persons_id_status');
    assertReportPlan($this, reportQueries(fn ($repo) => $repo->idStatusCounts(3)));
});

it('counts the unlinked values through the index of each column', function () {
    $queries = reportQueries(fn ($repo) => $repo->unlinkedCounts(null));

    expect($queries)->toHaveCount(8);

    foreach ($queries as $query) {
        $this->assertNoFullScan($query['query'], $query['bindings']);
    }

    foreach (['idx_persons_structure', 'idx_persons_sector', 'idx_persons_region', 'idx_persons_org_task'] as $position => $index) {
        $this->assertUsesIndex($queries[$position * 2]['query'], $index, $queries[$position * 2]['bindings']);
    }
});

it('counts the review items through idx_data_reviews_status_type, alone and for one governorate', function () {
    assertReportPlan($this, reportQueries(fn ($repo) => $repo->reviewCounts(null, null, null)), 'idx_data_reviews_status_type');
    assertReportPlan($this, reportQueries(fn ($repo) => $repo->reviewCounts(null, DataReviewType::NameConflict, DataReviewStatus::Open)), 'idx_data_reviews_status_type');

    $queries = reportQueries(fn ($repo) => $repo->reviewCounts(3, null, DataReviewStatus::Open));

    $this->assertNoFullScan($queries[0]['query'], $queries[0]['bindings']);
});

it('leaves no index recommendation open: the deleted_at index exists', function () {
    $keys = collect(DB::select('SHOW INDEX FROM persons'))->pluck('Key_name');

    expect($keys)->toContain('idx_persons_is_deleted');
});
