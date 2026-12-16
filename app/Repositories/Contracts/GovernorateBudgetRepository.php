<?php

namespace App\Repositories\Contracts;

use App\Models\GovernorateBudgetEntry;
use App\Services\Budgets\BudgetLineRef;
use App\Services\Budgets\BudgetPeriod;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Every figure of the monthly report is one grouped query per source, in the period's currency, with the sums as
 * decimal strings. A line is a governorate or a fund; a disbursed record is charged to its fund when it has one.
 *
 * @phpstan-type EntryGroup array{governorate_id: int|null, budget_fund_id: int|null, carried: string, monthly: string, extra: string}
 * @phpstan-type SpendGroup array{governorate_id: int|null, budget_fund_id: int|null, budget_governorate_id: int|null, before: string, month: string}
 */
interface GovernorateBudgetRepository
{
    /** @param  array<string, mixed>  $attributes */
    public function addEntry(array $attributes): GovernorateBudgetEntry;

    /**
     * One insert for a whole grid of lines.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function addEntries(array $rows): void;

    /**
     * The ledger up to the end of the month: everything before it (the carried part) and the month's own monthly and
     * extra amounts, by the budget month of each entry.
     *
     * @param  BudgetLineRef|null  $line  only this line's groups (the home page of one governorate); null for the whole sheet
     * @return list<EntryGroup>
     */
    public function entrySums(BudgetPeriod $period, ?BudgetLineRef $line = null): array;

    /**
     * Disbursed case studies up to the end of the month (business days): what was spent before it and in it.
     *
     * @param  BudgetLineRef|null  $line  as `entrySums()`
     * @return list<SpendGroup>
     */
    public function studySpend(BudgetPeriod $period, ?BudgetLineRef $line = null): array;

    /**
     * Disbursed humanitarian cases, as `studySpend()`.
     *
     * @param  BudgetLineRef|null  $line  as `entrySums()`
     * @return list<SpendGroup>
     */
    public function externalSpend(BudgetPeriod $period, ?BudgetLineRef $line = null): array;

    /** @return list<int> the active governorates in their order */
    public function activeGovernorateIds(): array;

    /** @return LengthAwarePaginator<int, GovernorateBudgetEntry> newest first, with the creator's name */
    public function entriesPage(BudgetLineRef $line, int $perPage): LengthAwarePaginator;
}
