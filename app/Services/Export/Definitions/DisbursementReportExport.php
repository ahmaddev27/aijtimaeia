<?php

namespace App\Services\Export\Definitions;

use App\Services\Export\ExportCriteria;
use App\Services\Reports\CaseStudyReportDefinition;
use App\Services\Reports\CaseStudyReportFilters;
use App\Services\Reports\DisbursementReportService;

/** The disbursement report (FR-RPT-06): count and total per currency by governorate, by `disbursed_at`. */
final class DisbursementReportExport extends CaseStudyReportDefinition
{
    public const KEY = 'report_disbursements';

    public function __construct(private readonly DisbursementReportService $reports) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return (string) __('reports_cases.disbursements.title');
    }

    public function fileStem(): string
    {
        return 'report-disbursements';
    }

    public function columns(ExportCriteria $criteria): array
    {
        return array_values((array) __('reports_cases.disbursements.columns'));
    }

    public function columnKeys(ExportCriteria $criteria): array
    {
        return ['governorate', 'count', 'amount', 'currency'];
    }

    /** @return array<string, string> every column key the definition can write, with its Arabic heading */
    public function columnHeadings(): array
    {
        return (array) __('reports_cases.disbursements.columns');
    }

    protected function hasStatus(): bool
    {
        return false;
    }

    protected function tableRows(CaseStudyReportFilters $filters): array
    {
        return $this->reports->tableRows($filters);
    }
}
