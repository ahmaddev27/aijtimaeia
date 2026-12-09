<?php

namespace App\Services\Reports;

use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Enums\DataReviewType;
use App\Enums\ExternalCaseStatus;
use App\Repositories\Contracts\DashboardStatsRepository;
use App\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Runs the aggregate queries. "This month" starts at 00:00 on the 1st in the business zone and is converted to UTC
 * before it reaches the query, so a study disbursed at 23:30 UTC on 31 December already counts for January.
 */
class DashboardStatsCalculator
{
    public function __construct(private readonly DashboardStatsRepository $stats) {}

    private const MONTHS = 12;

    private const GOVERNORATES = 10;

    /**
     * @return array<string, mixed> see docs/DATA_MODEL.md section 8 for the keys of `stats:dashboard`
     */
    public function compute(): array
    {
        $start = BusinessTime::now()->startOfMonth();
        $from = $start->utc();
        $to = $start->addMonth()->utc();
        $months = $this->monthRanges($start);

        return [
            'persons' => $this->stats->personCount(),
            'persons_needing_review' => $this->stats->personsNeedingReviewCount(),
            'persons_by_governorate' => $this->governorates(),
            'pending' => $this->stats->pendingCaseStudyCount(),
            'oldest_pending_at' => $this->stats->oldestPendingCreatedAt()?->utc()->toIso8601String(),
            'by_status' => $this->statusCounts(),
            'disbursed_month' => $this->perCurrency($this->stats->disbursedTotalsByCurrency($from, $to)),
            'rejected_month' => $this->stats->rejectedCount($from, $to),
            'created_by_month' => $this->createdSeries($start, $months),
            'created_month' => $this->stats->createdCountsByMonth([['from' => $from, 'to' => $to]])[0],
            'disbursed_by_month' => $this->disbursedSeries($start, $months),
            'open_reviews_by_type' => $this->reviewTypes(),
            'external' => $this->external($from, $to),
        ];
    }

    /**
     * The humanitarian-cases section (#207), apart from the structure's numbers: cases per stage, and what was
     * disbursed and rejected this month. Every currency has its own total.
     *
     * @return array{by_status: array<string, int>, disbursed_month: array<string, string>, rejected_month: int}
     */
    private function external(CarbonInterface $from, CarbonInterface $to): array
    {
        $counts = $this->stats->externalCaseStatusCounts();

        return [
            'by_status' => array_combine(
                array_map(fn (ExternalCaseStatus $status): string => $status->value, ExternalCaseStatus::cases()),
                array_map(fn (ExternalCaseStatus $status): int => $counts[$status->value] ?? 0, ExternalCaseStatus::cases()),
            ),
            'disbursed_month' => $this->perCurrency($this->stats->externalDisbursedTotalsByCurrency($from, $to)),
            'rejected_month' => $this->stats->externalRejectedCount($from, $to),
        ];
    }

    /**
     * The last 12 months, oldest first, as UTC ranges drawn at the business zone midnight.
     *
     * @return list<array{from: CarbonInterface, to: CarbonInterface}>
     */
    private function monthRanges(CarbonImmutable $currentMonth): array
    {
        return array_map(fn (int $back): array => [
            'from' => $currentMonth->subMonths($back)->utc(),
            'to' => $currentMonth->subMonths($back - 1)->utc(),
        ], range(self::MONTHS - 1, 0));
    }

    /**
     * @param  list<array{from: CarbonInterface, to: CarbonInterface}>  $months
     * @return list<array{month: string, total: int}>
     */
    private function createdSeries(CarbonImmutable $currentMonth, array $months): array
    {
        $counts = $this->stats->createdCountsByMonth($months);

        return array_map(fn (int $i): array => ['month' => $this->label($currentMonth, $i), 'total' => $counts[$i]], array_keys($months));
    }

    /**
     * One row per month, one amount per currency. Currencies are separate columns and never added.
     *
     * @param  list<array{from: CarbonInterface, to: CarbonInterface}>  $months
     * @return list<array<string, string>>
     */
    private function disbursedSeries(CarbonImmutable $currentMonth, array $months): array
    {
        $totals = $this->stats->disbursedTotalsByMonth($months);

        return array_map(function (int $i) use ($currentMonth, $totals): array {
            $row = ['month' => $this->label($currentMonth, $i)];

            foreach (Currency::cases() as $currency) {
                $row[$currency->value] = number_format((float) ($totals[$currency->value][$i] ?? 0), 2, '.', '');
            }

            return $row;
        }, array_keys($months));
    }

    /** Month `$index` of the 12 (0 = oldest) as `YYYY-MM`. */
    private function label(CarbonImmutable $currentMonth, int $index): string
    {
        return $currentMonth->subMonths(self::MONTHS - 1 - $index)->format('Y-m');
    }

    /** @return array{pending: int, disbursed: int, rejected: int} */
    private function statusCounts(): array
    {
        $counts = $this->stats->caseStudyStatusCounts();

        return [
            'pending' => $counts[CaseStudyStatus::Pending->value] ?? 0,
            'disbursed' => $counts[CaseStudyStatus::Disbursed->value] ?? 0,
            'rejected' => $counts[CaseStudyStatus::Rejected->value] ?? 0,
        ];
    }

    /** @return list<array{id: int, name: string, total: int}> */
    private function governorates(): array
    {
        $counts = $this->stats->personCountsByGovernorate(self::GOVERNORATES);
        $names = $this->stats->governorateNames(array_keys($counts));
        $rows = [];

        foreach ($counts as $id => $total) {
            $rows[] = ['id' => $id, 'name' => (string) ($names[$id] ?? ''), 'total' => $total];
        }

        return $rows;
    }

    /** @return list<array{type: string, label: string, total: int}> */
    private function reviewTypes(): array
    {
        $counts = $this->stats->openReviewCountsByType();
        $rows = [];

        foreach (DataReviewType::cases() as $type) {
            ($counts[$type->value] ?? 0) > 0 && $rows[] = ['type' => $type->value, 'label' => $type->label(), 'total' => $counts[$type->value]];
        }

        usort($rows, fn (array $a, array $b): int => $b['total'] <=> $a['total']);

        return $rows;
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
