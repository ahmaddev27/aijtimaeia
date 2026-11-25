<?php

namespace App\Services\Reports;

use App\Repositories\Contracts\CaseStudyReportRepository;

/**
 * FR-RPT-06: what was disbursed by `disbursed_at`, per governorate, with the count and one total per currency.
 * A reverted study is pending again with no `disbursed_at`, so it is never part of these numbers.
 */
class DisbursementReportService
{
    public const CACHE_NAME = 'disbursements';

    public function __construct(
        private readonly CaseStudyReportRepository $reports,
        private readonly ReportCache $cache,
        private readonly CaseStudyReportShaper $shaper,
    ) {}

    /**
     * @return array{totals: array<string, mixed>, by_governorate: list<array<string, mixed>>}
     */
    public function report(CaseStudyReportFilters $filters): array
    {
        $groups = $this->groups($filters);

        return [
            'totals' => $this->shaper->totals($groups),
            'by_governorate' => $this->shaper->byGovernorate($groups),
        ];
    }

    /** @return list<list<scalar|null>> the lines of the Excel and PDF tables, totals included */
    public function tableRows(CaseStudyReportFilters $filters): array
    {
        return $this->shaper->tableRows($this->groups($filters), withStatus: false);
    }

    /** @return list<array{governorate_id: int|null, currency: string, count: int, total: string}> */
    private function groups(CaseStudyReportFilters $filters): array
    {
        return $this->cache->remember(self::CACHE_NAME, $filters->toArray(), fn (): array => $this->reports->disbursementGroups($filters));
    }
}
