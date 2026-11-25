<?php

use App\Enums\CaseStudyStatus;
use App\Repositories\Contracts\CaseStudyReportRepository;
use App\Services\Reports\CaseStudyReportFilters;
use Illuminate\Support\Facades\DB;
use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

beforeEach(fn () => ExplainDataset::seeded());

afterAll(fn () => ExplainDataset::purge());

/**
 * Runs the repository call and returns the single SQL statement it really sent, with its bindings.
 *
 * @return array{query: string, bindings: array<int, mixed>}
 */
function reportQuery(Closure $run): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $run(app(CaseStudyReportRepository::class));
    DB::disableQueryLog();

    $queries = DB::getQueryLog();
    expect($queries)->toHaveCount(1);

    return $queries[0];
}

/** A week inside the seeded letter dates (the dataset spreads them over the year), so the range is selective. */
function reportWeek(): array
{
    $start = now()->startOfYear()->addDays(40);

    return [$start->toDateString(), $start->addDays(7)->toDateString()];
}

it('serves the case-study report of a period alone through letter_date', function () {
    [$from, $to] = reportWeek();
    $query = reportQuery(fn ($repo) => $repo->studyGroups(new CaseStudyReportFilters($from, $to)));

    $this->assertNoFullScan($query['query'], $query['bindings']);
    $this->assertUsesIndex($query['query'], 'idx_case_studies_letter_date', $query['bindings']);
});

it('serves the case-study report of governorate, status and period through (governorate_id, status, letter_date)', function () {
    [, $to] = reportWeek();
    $filters = new CaseStudyReportFilters(now()->startOfYear()->toDateString(), $to, 3, CaseStudyStatus::Pending);
    $query = reportQuery(fn ($repo) => $repo->studyGroups($filters));

    $this->assertNoFullScan($query['query'], $query['bindings']);
    $this->assertUsesIndex($query['query'], 'idx_case_studies_gov_status_date', $query['bindings']);
});

it('serves the disbursement report of a period through disbursed_at', function () {
    [$from, $to] = reportWeek();
    $query = reportQuery(fn ($repo) => $repo->disbursementGroups(new CaseStudyReportFilters($from, $to)));

    $this->assertNoFullScan($query['query'], $query['bindings']);
    $this->assertUsesIndex($query['query'], 'idx_case_studies_disbursed_at', $query['bindings']);
});

it('serves the disbursement report of a governorate and a period through disbursed_at', function () {
    [$from, $to] = reportWeek();
    $query = reportQuery(fn ($repo) => $repo->disbursementGroups(new CaseStudyReportFilters($from, $to, 3)));

    $this->assertNoFullScan($query['query'], $query['bindings']);
    $this->assertUsesIndex($query['query'], 'idx_case_studies_disbursed_at', $query['bindings']);
});
