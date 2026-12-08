<?php

namespace App\Repositories\Contracts;

use App\Models\GovernorateBudgetEntry;
use App\Services\Budgets\BudgetFilters;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Every figure is one grouped query, `[governorate_id, currency, total]` per group with the total as a decimal string.
 *
 * @phpstan-type Group array{governorate_id: int, currency: string, total: string}
 */
interface GovernorateBudgetRepository
{
    /** @param  array{governorate_id: int, currency: string, amount: string, entry_date: string, note: string|null, created_by: int}  $attributes */
    public function addEntry(array $attributes): GovernorateBudgetEntry;

    /**
     * The ledger sum (allocations minus corrections), by the entry's own date.
     *
     * @return list<Group>
     */
    public function allocatedGroups(BudgetFilters $filters): array;

    /**
     * Disbursed case studies, by the moment of the disbursement.
     *
     * @return list<Group>
     */
    public function studySpentGroups(BudgetFilters $filters): array;

    /**
     * Disbursed humanitarian cases, by the moment of the disbursement.
     *
     * @return list<Group>
     */
    public function externalSpentGroups(BudgetFilters $filters): array;

    /** @return LengthAwarePaginator<int, GovernorateBudgetEntry> newest first, with the creator's name */
    public function entriesPage(int $governorateId, int $perPage): LengthAwarePaginator;
}
