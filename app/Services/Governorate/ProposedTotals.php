<?php

namespace App\Services\Governorate;

use App\Enums\Currency;
use App\Support\DecimalAmount;
use App\Support\Money;

/**
 * What a letter proposes in all, one total per currency: amounts of different currencies are never added together.
 * It reads the frozen rows of the letter, so a letter sent before the proposals existed has no totals.
 */
final class ProposedTotals
{
    /**
     * @param  list<array<string, mixed>>  $rows  the letter's snapshot rows
     * @return array<string, string> currency code => total with two decimals, in the order of the currency list
     */
    public function ofRows(array $rows): array
    {
        $byCurrency = [];

        foreach ($rows as $row) {
            $currency = Currency::tryFrom((string) ($row['proposed_currency'] ?? ''));
            $currency === null || ! isset($row['proposed_amount']) || $byCurrency[$currency->value][] = (string) $row['proposed_amount'];
        }

        $totals = [];

        foreach (Currency::cases() as $currency) {
            isset($byCurrency[$currency->value]) && $totals[$currency->value] = DecimalAmount::sum($byCurrency[$currency->value]);
        }

        return $totals;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<string> «450 شيكل», one per currency in use
     */
    public function labels(array $rows): array
    {
        $labels = [];

        foreach ($this->ofRows($rows) as $code => $total) {
            $labels[] = Money::exact($total, Currency::from($code));
        }

        return $labels;
    }
}
