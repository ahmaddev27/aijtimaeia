<?php

use App\Enums\Currency;
use App\Models\Governorate;
use App\Repositories\Contracts\GovernorateBudgetRepository;
use App\Services\Budgets\BudgetLineRef;
use App\Services\Budgets\BudgetMonth;
use App\Services\Budgets\BudgetPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BudgetTestKit as Kit;
use Tests\Support\ExplainAssertions;
use Tests\Support\FakeNationalId;

uses(RefreshDatabase::class, ExplainAssertions::class);

// The ledger, the humanitarian-spending and the ledger-page queries of the monthly budget report on tables big enough for the optimizer to prefer
// the indexes.
beforeEach(function () {
    $governorates = Governorate::factory()->count(5)->create()->pluck('id')->all();
    $now = now()->toDateTimeString();
    $persons = [];
    $ids = [];

    for ($i = 1; $i <= 300; $i++) {
        do {
            $id = FakeNationalId::withChecksum();
        } while (isset($ids[$id]));
        $ids[$id] = true;
        $persons[] = [
            'national_id' => $id, 'id_status' => 'valid', 'full_name' => "اسم تجريبي {$i}", // @fake-pii
            'search_name' => "اسم تجريبي {$i}", 'governorate_id' => $governorates[$i % 5], 'created_at' => $now, 'updated_at' => $now,
        ];
    }
    DB::table('external_persons')->insert($persons);
    $personIds = DB::table('external_persons')->orderBy('id')->pluck('id')->all();

    foreach (array_chunk(range(1, 6000), 1000) as $chunk) {
        DB::table('external_cases')->insert(array_map(function (int $i) use ($personIds, $governorates, $now): array {
            $disbursed = $i % 6 === 4;

            return [
                'external_person_id' => $personIds[$i % 300], 'governorate_id' => $governorates[$i % 5], 'outgoing_number' => $i, 'outgoing_year' => 2026,
                'letter_date' => now()->subDays($i % 400)->toDateString(), 'person_snapshot' => '{}', 'family_size' => 5, 'housing_type' => 'owned',
                'case_description' => 'x', 'status' => $disbursed ? 'disbursed' : 'governorate_approved', 'batch_id' => null, 'amount' => 10,
                'currency' => $i % 2 ? 'USD' : 'ILS', 'disbursed_at' => $disbursed ? now()->subDays($i % 365)->toDateTimeString() : null,
                'created_at' => $now, 'updated_at' => $now,
            ];
        }, $chunk));
    }

    $funds = array_map(fn ($fund): int => $fund->id, Kit::seedFunds());
    $entries = [];
    for ($i = 1; $i <= 3000; $i++) {
        $day = now()->subDays($i % 365);
        $fund = $i % 6 === 0 ? $funds[$i % 2] : null;
        $entries[] = [
            'governorate_id' => $fund === null ? $governorates[$i % 5] : null, 'budget_fund_id' => $fund, 'currency' => $i % 2 ? 'USD' : 'ILS',
            'kind' => $i % 7 === 0 ? 'extra' : 'monthly', 'budget_month' => $day->startOfMonth()->toDateString(), 'amount' => $i % 50 + 1,
            'entry_date' => $day->toDateString(), 'created_at' => $now, 'updated_at' => $now,
        ];
    }
    foreach (array_chunk($entries, 1000) as $chunk) {
        DB::table('governorate_budget_entries')->insert($chunk);
    }
    DB::statement('ANALYZE TABLE external_cases, external_persons, governorate_budget_entries');

    $this->governorateId = $governorates[0];
    $this->fundId = $funds[0];
});

/**
 * Runs the callback and returns the single SELECT it sent, so the plan is the real one.
 *
 * @return array{query: string, bindings: array<int, mixed>}
 */
function budgetSelect(Closure $run): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $run(app(GovernorateBudgetRepository::class));
    DB::disableQueryLog();

    $queries = DB::getQueryLog();
    expect($queries)->toHaveCount(1);

    return $queries[0];
}

/**
 * The ledger page query of a line, as it was really sent.
 *
 * @return array{query: string, bindings: array<int, mixed>}
 */
function budgetPage(BudgetLineRef $line): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    app(GovernorateBudgetRepository::class)->entriesPage($line, 25);
    DB::disableQueryLog();

    $page = collect(DB::getQueryLog())->first(fn (array $entry): bool => str_contains($entry['query'], 'from `governorate_budget_entries`') && str_contains($entry['query'], 'limit'));
    expect($page)->not->toBeNull();

    return $page;
}

it('sums the ledger of a month and everything before it through the covering month index', function () {
    $period = new BudgetPeriod(BudgetMonth::ofDate(now()->subMonths(2)->toDateString()), Currency::Usd);
    $query = budgetSelect(fn ($repo) => $repo->entrySums($period));

    $this->assertNoFullScan($query['query'], $query['bindings']);
    $this->assertUsesIndex($query['query'], 'idx_budget_entries_month', $query['bindings']);
});

it('sums the humanitarian spending of a month through disbursed_at', function () {
    $period = new BudgetPeriod(BudgetMonth::ofDate(now()->subMonths(11)->toDateString()), Currency::Ils);
    $query = budgetSelect(fn ($repo) => $repo->externalSpend($period));

    $this->assertNoFullScan($query['query'], $query['bindings']);
    $this->assertUsesIndex($query['query'], 'idx_external_cases_disbursed_at', $query['bindings']);
});

it('sums the humanitarian spending of one governorate line without a full scan', function () {
    $period = new BudgetPeriod(BudgetMonth::ofDate(now()->subMonths(11)->toDateString()), Currency::Ils);
    $query = budgetSelect(fn ($repo) => $repo->externalSpend($period, BudgetLineRef::governorate($this->governorateId)));

    $this->assertNoFullScan($query['query'], $query['bindings']);
});

// The index backs the foreign key to governorates: InnoDB runs this lookup to refuse deleting a governorate that a case is charged to.
it('finds the cases charged to a chosen governorate through its index', function () {
    $sql = 'select id from external_cases where budget_governorate_id = ? limit 1';

    $this->assertAccessPath($sql, 'external_cases', 'idx_external_cases_budget_governorate', ['ref'], [1]);
});

it('pages the ledger of a governorate without a full scan', function () {
    $page = budgetPage(BudgetLineRef::governorate($this->governorateId));

    $this->assertNoFullScan($page['query'], $page['bindings']);
});

it('pages the ledger of a fund without a full scan', function () {
    $page = budgetPage(BudgetLineRef::fund($this->fundId));

    $this->assertNoFullScan($page['query'], $page['bindings']);
});

it('has the ledger indexes', function () {
    $indexes = collect(DB::select('SHOW INDEX FROM governorate_budget_entries'))->pluck('Key_name')->all();

    expect($indexes)->toContain('idx_budget_entries_month', 'idx_budget_entries_gov_date', 'idx_budget_entries_fund_date', 'idx_budget_entries_created_by');
});
