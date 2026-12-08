<?php

use App\Enums\Currency;
use App\Models\Governorate;
use App\Repositories\Contracts\GovernorateBudgetRepository;
use App\Services\Budgets\BudgetFilters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExplainAssertions;
use Tests\Support\FakeNationalId;

uses(RefreshDatabase::class, ExplainAssertions::class);

// The ledger and humanitarian-spending queries of the budget report on tables big enough for the optimizer to prefer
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
                'case_description' => 'x', 'status' => $disbursed ? 'disbursed' : 'pending_governorate', 'batch_id' => null, 'amount' => 10,
                'currency' => $i % 2 ? 'USD' : 'ILS', 'disbursed_at' => $disbursed ? now()->subDays($i % 365)->toDateTimeString() : null,
                'created_at' => $now, 'updated_at' => $now,
            ];
        }, $chunk));
    }

    $entries = [];
    for ($i = 1; $i <= 3000; $i++) {
        $entries[] = [
            'governorate_id' => $governorates[$i % 5], 'currency' => $i % 2 ? 'USD' : 'ILS', 'amount' => $i % 50 + 1,
            'entry_date' => now()->subDays($i % 365)->toDateString(), 'created_at' => $now, 'updated_at' => $now,
        ];
    }
    foreach (array_chunk($entries, 1000) as $chunk) {
        DB::table('governorate_budget_entries')->insert($chunk);
    }
    DB::statement('ANALYZE TABLE external_cases, external_persons, governorate_budget_entries');

    $this->governorateId = $governorates[0];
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

it('sums the ledger of a period through the covering report index', function () {
    $filters = new BudgetFilters(now()->subDays(20)->toDateString(), now()->subDays(10)->toDateString());
    $query = budgetSelect(fn ($repo) => $repo->allocatedGroups($filters));

    $this->assertNoFullScan($query['query'], $query['bindings']);
    $this->assertUsesIndex($query['query'], 'idx_budget_entries_report', $query['bindings']);
});

it('sums the cumulative ledger of one governorate and currency through the covering report index', function () {
    $filters = new BudgetFilters(null, null, $this->governorateId, Currency::Usd);
    $query = budgetSelect(fn ($repo) => $repo->allocatedGroups($filters));

    $this->assertNoFullScan($query['query'], $query['bindings']);
    $this->assertUsesIndex($query['query'], 'idx_budget_entries_report', $query['bindings']);
});

it('sums the humanitarian spending of a period through disbursed_at', function () {
    $filters = new BudgetFilters(now()->subDays(20)->toDateString(), now()->subDays(10)->toDateString());
    $query = budgetSelect(fn ($repo) => $repo->externalSpentGroups($filters));

    $this->assertNoFullScan($query['query'], $query['bindings']);
    $this->assertUsesIndex($query['query'], 'idx_external_cases_disbursed_at', $query['bindings']);
});

it('sums the humanitarian spending of one governorate through its governorate index', function () {
    $query = budgetSelect(fn ($repo) => $repo->externalSpentGroups(new BudgetFilters(null, null, $this->governorateId, Currency::Ils)));

    $this->assertNoFullScan($query['query'], $query['bindings']);
});

it('pages the ledger of a governorate without a full scan', function () {
    DB::flushQueryLog();
    DB::enableQueryLog();
    app(GovernorateBudgetRepository::class)->entriesPage($this->governorateId, 25);
    DB::disableQueryLog();

    $page = collect(DB::getQueryLog())->first(fn (array $entry): bool => str_contains($entry['query'], 'from `governorate_budget_entries`') && str_contains($entry['query'], 'limit'));

    expect($page)->not->toBeNull();
    $this->assertNoFullScan($page['query'], $page['bindings']);
});

it('has the ledger indexes', function () {
    $indexes = collect(DB::select('SHOW INDEX FROM governorate_budget_entries'))->pluck('Key_name')->all();

    expect($indexes)->toContain('idx_budget_entries_report', 'idx_budget_entries_gov_date', 'idx_budget_entries_created_by');
});
