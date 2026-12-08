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

    /** People with at least one open data review. */
    public function personsNeedingReviewCount(): int;

    public function oldestPendingCreatedAt(): ?CarbonInterface;

    /**
     * Studies created in each range, in the order of the ranges.
     *
     * @param  list<array{from: CarbonInterface, to: CarbonInterface}>  $rangesUtc
     * @return list<int>
     */
    public function createdCountsByMonth(array $rangesUtc): array;

    /**
     * Disbursed totals per range, keyed by currency code (only currencies that have a row), one string per range.
     * Currencies are never added together.
     *
     * @param  list<array{from: CarbonInterface, to: CarbonInterface}>  $rangesUtc
     * @return array<string, list<string>>
     */
    public function disbursedTotalsByMonth(array $rangesUtc): array;

    /** @return array<string, int> status value => studies */
    public function caseStudyStatusCounts(): array;

    /** @return array<int, int> governorate id => people, biggest first, without people that have no governorate */
    public function personCountsByGovernorate(int $limit): array;

    /**
     * @param  list<int>  $ids
     * @return array<int, string> governorate id => name
     */
    public function governorateNames(array $ids): array;

    /** @return array<string, int> review type value => open reviews */
    public function openReviewCountsByType(): array;

    /**
     * The newest pending studies, for the "recent activity" list.
     *
     * @return list<array{id: int, outgoing_number: string, name: string, letter_date: string}>
     */
    public function recentPending(int $limit): array;

    /**
     * Humanitarian cases (the external section) in each stage. A section of its own: its numbers are never added to
     * the structure's.
     *
     * @return array<string, int> status value => cases
     */
    public function externalCaseStatusCounts(): array;

    /**
     * Sum of `amount` of the humanitarian cases disbursed in [from, to), keyed by currency code. Only currencies that
     * have a row are returned.
     *
     * @return array<string, string>
     */
    public function externalDisbursedTotalsByCurrency(CarbonInterface $fromUtc, CarbonInterface $toUtc): array;

    public function externalRejectedCount(CarbonInterface $fromUtc, CarbonInterface $toUtc): int;
}
