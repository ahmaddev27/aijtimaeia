<?php

use App\Enums\Currency;
use App\Repositories\Contracts\GovernorateBudgetRepository;
use App\Services\Budgets\BudgetMonth;
use App\Services\Budgets\BudgetPeriod;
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

it('sums the case-study spending of a month and everything before it through disbursed_at', function () {
    $period = new BudgetPeriod(new BudgetMonth(now()->year, 1), Currency::Usd);
    $query = studySpendQuery(fn ($repo) => $repo->studySpend($period));

    $this->assertNoFullScan($query['query'], $query['bindings']);
    $this->assertUsesIndex($query['query'], 'idx_case_studies_disbursed_at', $query['bindings']);
});
