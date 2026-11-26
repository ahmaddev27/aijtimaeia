<?php

namespace App\Repositories\Contracts;

use App\Services\Reports\CaseStudyReportFilters;

/**
 * The aggregate queries behind the case-study and disbursement reports. Soft-deleted studies are never counted, and
 * every group keeps its own currency: no query adds USD to ILS.
 */
interface CaseStudyReportRepository
{
    /**
     * Studies with `letter_date` in the period, grouped by governorate, status and currency.
     *
     * @return list<array{governorate_id: int|null, status: string, currency: string|null, count: int, total: string|null}>
     */
    public function studyGroups(CaseStudyReportFilters $filters): array;

    /**
     * Studies that are disbursed now (a reverted one is pending again) with `disbursed_at` in the period, grouped by
     * governorate and currency. The status filter does not apply here.
     *
     * @return list<array{governorate_id: int|null, currency: string, count: int, total: string}>
     */
    public function disbursementGroups(CaseStudyReportFilters $filters): array;
}
