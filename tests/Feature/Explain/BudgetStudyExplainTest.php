<?php

use App\Enums\Currency;
use App\Repositories\Contracts\GovernorateBudgetRepository;
use App\Services\Budgets\BudgetLineRef;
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

// The index backs the foreign key to budget_funds: the lookup of the studies charged to one fund, which InnoDB also runs to refuse deleting a fund in use.
it('finds the studies charged to a fund through the fund index', function () {
    $sql = 'select id from case_studies where budget_fund_id = ? limit 1';

    $this->assertAccessPath($sql, 'case_studies', 'idx_case_studies_budget_fund', ['ref'], [1]);
});

// The line filter charges a study to its chosen governorate, else its own: the date range still bounds the rows.
it('sums the spending of one governorate line without a full scan', function () {
    $period = new BudgetPeriod(new BudgetMonth(now()->year, 1), Currency::Usd);
    $query = studySpendQuery(fn ($repo) => $repo->studySpend($period, BudgetLineRef::governorate(1)));

    $this->assertNoFullScan($query['query'], $query['bindings']);
});

// The index backs the foreign key to governorates: InnoDB runs this lookup to refuse deleting a governorate that a study is charged to.
it('finds the studies charged to a chosen governorate through its index', function () {
    $sql = 'select id from case_studies where budget_governorate_id = ? limit 1';

    $this->assertAccessPath($sql, 'case_studies', 'idx_case_studies_budget_governorate', ['ref'], [1]);
});
