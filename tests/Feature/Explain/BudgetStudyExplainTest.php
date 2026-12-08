<?php

use App\Enums\Currency;
use App\Repositories\Contracts\GovernorateBudgetRepository;
use App\Services\Budgets\BudgetFilters;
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
function studySpendQuery(Closure $run): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $run(app(GovernorateBudgetRepository::class));
    DB::disableQueryLog();

    $queries = DB::getQueryLog();
    expect($queries)->toHaveCount(1);

    return $queries[0];
}

it('sums the case-study spending of a period through disbursed_at', function () {
    $from = now()->startOfYear()->addDays(40);
    $filters = new BudgetFilters($from->toDateString(), $from->addDays(7)->toDateString());
    $query = studySpendQuery(fn ($repo) => $repo->studySpentGroups($filters));

    $this->assertNoFullScan($query['query'], $query['bindings']);
    $this->assertUsesIndex($query['query'], 'idx_case_studies_disbursed_at', $query['bindings']);
});

it('sums the case-study spending of one governorate through its governorate index', function () {
    $query = studySpendQuery(fn ($repo) => $repo->studySpentGroups(new BudgetFilters(null, null, 3, Currency::Usd)));

    $this->assertNoFullScan($query['query'], $query['bindings']);
    $this->assertUsesIndex($query['query'], 'idx_case_studies_gov_status_date', $query['bindings']);
});
