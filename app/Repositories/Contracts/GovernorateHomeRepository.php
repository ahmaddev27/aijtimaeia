<?php

namespace App\Repositories\Contracts;

use App\Services\Budgets\BudgetMonth;

/**
 * The counts behind the home page of a governorate account (#281): one grouped query per source, bound to one
 * governorate and one month (read in the business zone), and numbers only: no name, id number or phone leaves it.
 *
 * @phpstan-type RequestGroup array{source: string, status: string, total: int}
 * @phpstan-type LetterTotals array{letters: int, requests: int}
 * @phpstan-type StudyGroup array{status: string, currency: string|null, total: int, amount: string}
 */
interface GovernorateHomeRepository
{
    /**
     * The governorate's requests created in the month, by where they came from and where they stand.
     *
     * @return list<RequestGroup>
     */
    public function requestGroups(int $governorateId, BudgetMonth $month): array;

    /**
     * The letters the governorate sent in the month, and how many requests they carry.
     *
     * @return LetterTotals
     */
    public function letterTotals(int $governorateId, BudgetMonth $month): array;

    /**
     * The studies the governorate's letters made in the month, by status and currency, with the amount of each group
     * (only a disbursed study has one).
     *
     * @return list<StudyGroup>
     */
    public function studyGroups(int $governorateId, BudgetMonth $month): array;
}
