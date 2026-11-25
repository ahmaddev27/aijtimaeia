<?php

namespace App\Services\Reports;

use App\Enums\Currency;
use App\Repositories\Contracts\DashboardStatsRepository;
use App\Support\BusinessTime;

/**
 * Runs the aggregate queries. "This month" starts at 00:00 on the 1st in Asia/Gaza and is converted to UTC
 * before it reaches the query, so a study disbursed at 23:30 UTC on 31 December already counts for January.
 */
class DashboardStatsCalculator
{
    public function __construct(private readonly DashboardStatsRepository $stats) {}

    /**
     * @return array{persons: int, pending: int, disbursed_month: array<string, string>, rejected_month: int}
     */
    public function compute(): array
    {
        $start = BusinessTime::now()->startOfMonth();
        $from = $start->utc();
        $to = $start->addMonth()->utc();

        return [
            'persons' => $this->stats->personCount(),
            'pending' => $this->stats->pendingCaseStudyCount(),
            'disbursed_month' => $this->perCurrency($this->stats->disbursedTotalsByCurrency($from, $to)),
            'rejected_month' => $this->stats->rejectedCount($from, $to),
        ];
    }

    /**
     * Every currency is present, so the page can show a zero instead of hiding it.
     *
     * @param  array<string, string>  $totals
     * @return array<string, string>
     */
    private function perCurrency(array $totals): array
    {
        $result = [];

        foreach (Currency::cases() as $currency) {
            $result[$currency->value] = number_format((float) ($totals[$currency->value] ?? 0), 2, '.', '');
        }

        return $result;
    }
}
