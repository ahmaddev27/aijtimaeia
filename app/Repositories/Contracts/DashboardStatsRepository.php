<?php

namespace App\Repositories\Contracts;

use Carbon\CarbonInterface;

/** The aggregate queries behind the dashboard. Amounts are summed per currency and never mixed. */
interface DashboardStatsRepository
{
    public function personCount(): int;

    public function pendingCaseStudyCount(): int;

    /**
     * Sum of `amount` of the studies disbursed in [from, to), keyed by currency code. Only currencies that
     * have a row are returned.
     *
     * @return array<string, string>
     */
    public function disbursedTotalsByCurrency(CarbonInterface $fromUtc, CarbonInterface $toUtc): array;

    public function rejectedCount(CarbonInterface $fromUtc, CarbonInterface $toUtc): int;
}
