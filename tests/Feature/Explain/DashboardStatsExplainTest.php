<?php

use App\Repositories\Contracts\DashboardStatsRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

beforeEach(fn () => ExplainDataset::seeded());

afterAll(fn () => ExplainDataset::purge());

/** Runs the repository and returns the SQL it really sent, with bindings. */
function loggedQueries(Closure $run): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $run(app(DashboardStatsRepository::class));
    DB::disableQueryLog();

    return DB::getQueryLog();
}

it('serves the pending count through (status, created_at)', function () {
    $query = loggedQueries(fn ($repo) => $repo->pendingCaseStudyCount())[0];

    $this->assertNoFullScan($query['query'], $query['bindings']);
    $this->assertUsesIndex($query['query'], 'idx_case_studies_status_created', $query['bindings']);
});

it('serves the disbursed totals through disbursed_at', function () {
    $from = CarbonImmutable::parse('2026-01-01 00:00:00');
    $query = loggedQueries(fn ($repo) => $repo->disbursedTotalsByCurrency($from, $from->addMonth()))[0];

    $this->assertNoFullScan($query['query'], $query['bindings']);
    $this->assertUsesIndex($query['query'], 'idx_case_studies_disbursed_at', $query['bindings']);
});

it('serves the rejected count through rejected_at', function () {
    $from = CarbonImmutable::parse('2026-01-01 00:00:00');
    $query = loggedQueries(fn ($repo) => $repo->rejectedCount($from, $from->addMonth()))[0];

    $this->assertNoFullScan($query['query'], $query['bindings']);
    $this->assertUsesIndex($query['query'], 'idx_case_studies_rejected_at', $query['bindings']);
});

it('serves the per-governorate pending report shape through (governorate_id, status, letter_date)', function () {
    $sql = 'select governorate_id, count(*) as total from case_studies where governorate_id = ? and status = ? and letter_date >= ? and letter_date < ? and deleted_at is null group by governorate_id';
    $bindings = [1, 'pending', '2026-01-01', '2026-02-01'];

    $this->assertNoFullScan($sql, $bindings);
    $this->assertUsesIndex($sql, 'idx_case_studies_gov_status_date', $bindings);
});

it('counts persons: the plan is recorded, and no index serves a soft-delete-aware count', function () {
    $query = loggedQueries(fn ($repo) => $repo->personCount())[0];
    $plan = $this->explainRows($query['query'], $query['bindings']);

    // `persons` has no index on deleted_at, so this count reads the table. It runs only in the background job;
    // the missing index is reported in the PR. If one is added, tighten this to assertNoFullScan().
    expect($query['query'])->toContain('deleted_at')->and($plan)->not->toBeEmpty();
});
