<?php

namespace App\Services\ExternalCases;

use App\Enums\Currency;
use App\Repositories\Contracts\ExternalCaseRepository;
use App\Support\Money;

/**
 * How many requests each batch holds and what they total, per currency: the amounts of different currencies are
 * never added together. One grouped read serves a whole page of batches.
 */
class ExternalCaseBatchSummary
{
    public function __construct(private readonly ExternalCaseRepository $cases) {}

    /**
     * @param  list<int>  $batchIds
     * @return array<int, array{cases: int, totals: list<array{currency: string, currency_label: string, total: string, text: string}>}>
     */
    public function forBatches(array $batchIds): array
    {
        $summary = array_fill_keys($batchIds, ['cases' => 0, 'totals' => []]);

        foreach ($this->cases->totalsForBatches($batchIds) as $row) {
            $summary[$row['batch_id']]['cases'] += $row['cases'];
            $currency = $row['currency'] === null ? null : Currency::tryFrom($row['currency']);

            if ($currency !== null && $row['total'] !== null) {
                $summary[$row['batch_id']]['totals'][] = [
                    'currency' => $currency->value,
                    'currency_label' => $currency->label(),
                    'total' => $row['total'],
                    'text' => Money::format($row['total'], $currency),
                ];
            }
        }

        return $summary;
    }
}
