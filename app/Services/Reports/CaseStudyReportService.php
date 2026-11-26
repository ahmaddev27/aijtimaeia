<?php

namespace App\Services\Reports;

use App\Repositories\Contracts\CaseStudyReportRepository;

/** FR-RPT-05: case studies by letter date, governorate and status, with the count and one total per currency. */
class CaseStudyReportService
{
    public const CACHE_NAME = 'case-studies';

    public function __construct(
        private readonly CaseStudyReportRepository $reports,
        private readonly ReportCache $cache,
        private readonly CaseStudyReportShaper $shaper,
    ) {}

    /**
     * @return array{totals: array<string, mixed>, by_status: list<array<string, mixed>>, by_governorate: list<array<string, mixed>>}
     */
    public function report(CaseStudyReportFilters $filters): array
    {
        $groups = $this->groups($filters);

        return [
            'totals' => $this->shaper->totals($groups),
            'by_status' => $this->shaper->byStatus($groups),
            'by_governorate' => $this->shaper->byGovernorate($groups),
        ];
    }

    /** @return list<list<scalar|null>> the lines of the Excel and PDF tables, totals included */
    public function tableRows(CaseStudyReportFilters $filters): array
    {
        return $this->shaper->tableRows($this->groups($filters), withStatus: true);
    }

    /** @return list<array{governorate_id: int|null, status: string, currency: string|null, count: int, total: string|null}> */
    private function groups(CaseStudyReportFilters $filters): array
    {
        return $this->cache->remember(self::CACHE_NAME, $filters->toArray(), fn (): array => $this->reports->studyGroups($filters));
    }
}
