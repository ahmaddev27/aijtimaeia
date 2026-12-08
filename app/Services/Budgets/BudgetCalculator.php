<?php

namespace App\Services\Budgets;

use App\Support\MinorUnits;

/**
 * Puts the grouped sums of one currency together, line by line, as pure arithmetic on whole minor units. The carry-over
 * of a line is everything its ledger got before the month minus everything charged to it before the month, so it may be
 * negative, and no month is ever walked one by one.
 *
 * @phpstan-type EntryGroup array{governorate_id: int|null, budget_fund_id: int|null, carried: string, monthly: string, extra: string}
 * @phpstan-type SpendGroup array{governorate_id: int|null, budget_fund_id: int|null, before: string, month: string}
 */
class BudgetCalculator
{
    /**
     * @param  list<EntryGroup>  $entries
     * @param  list<SpendGroup>  $studies
     * @param  list<SpendGroup>  $external
     * @return array<string, array{ref: BudgetLineRef, spent: int, monthly: int, carried: int, extra: int}> by line key
     */
    public function figures(array $entries, array $studies, array $external): array
    {
        $figures = [];
        foreach ($entries as $group) {
            $ref = BudgetLineRef::charged($group['governorate_id'], $group['budget_fund_id']);
            if ($ref !== null) {
                $this->add($figures, $ref, 'carried', MinorUnits::fromDecimal($group['carried']));
                $this->add($figures, $ref, 'monthly', MinorUnits::fromDecimal($group['monthly']));
                $this->add($figures, $ref, 'extra', MinorUnits::fromDecimal($group['extra']));
            }
        }

        foreach ([...$studies, ...$external] as $group) {
            $ref = BudgetLineRef::charged($group['governorate_id'], $group['budget_fund_id']);
            if ($ref !== null) {
                $this->add($figures, $ref, 'carried', -MinorUnits::fromDecimal($group['before']));
                $this->add($figures, $ref, 'spent', MinorUnits::fromDecimal($group['month']));
            }
        }

        return $figures;
    }

    /**
     * @param  array<string, array{ref: BudgetLineRef, spent: int, monthly: int, carried: int, extra: int}>  $figures
     */
    private function add(array &$figures, BudgetLineRef $ref, string $part, int $minor): void
    {
        $figures[$ref->key()] ??= ['ref' => $ref, 'spent' => 0, 'monthly' => 0, 'carried' => 0, 'extra' => 0];
        $figures[$ref->key()][$part] += $minor;
    }
}
