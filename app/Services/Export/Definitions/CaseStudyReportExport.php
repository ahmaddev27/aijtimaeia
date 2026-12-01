<?php

namespace App\Services\Export\Definitions;

use App\Services\Export\ExportCriteria;
use App\Services\Reports\CaseStudyReportDefinition;
use App\Services\Reports\CaseStudyReportFilters;
use App\Services\Reports\CaseStudyReportService;

/** The case-study report (FR-RPT-05): count and total per currency by governorate and status. */
final class CaseStudyReportExport extends CaseStudyReportDefinition
{
    public const KEY = 'report_case_studies';

    public function __construct(private readonly CaseStudyReportService $reports) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return (string) __('reports_cases.case_studies.title');
    }

    public function fileStem(): string
    {
        return 'report-case-studies';
    }

    public function columns(ExportCriteria $criteria): array
    {
        return array_values((array) __('reports_cases.case_studies.columns'));
    }

    public function columnKeys(ExportCriteria $criteria): array
    {
        return ['governorate', 'status', 'count', 'amount', 'currency'];
    }

    /** @return array<string, string> every column key the definition can write, with its Arabic heading */
    public function columnHeadings(): array
    {
        return (array) __('reports_cases.case_studies.columns');
    }

    protected function hasStatus(): bool
    {
        return true;
    }

    protected function tableRows(CaseStudyReportFilters $filters): array
    {
        return $this->reports->tableRows($filters);
    }
}
