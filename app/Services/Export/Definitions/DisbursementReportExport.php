<?php

namespace App\Services\Export\Definitions;

use App\Services\Export\ExportCriteria;
use App\Services\Lookups\LookupMapCache;
use App\Services\Reports\CaseStudyReportDefinition;
use App\Services\Reports\CaseStudyReportFilters;
use App\Services\Reports\DisbursementReportService;

/** The disbursement report (FR-RPT-06): count and total per currency by governorate, by `disbursed_at`. */
final class DisbursementReportExport extends CaseStudyReportDefinition
{
    public const KEY = 'report_disbursements';

    public function __construct(LookupMapCache $lookups, private readonly DisbursementReportService $reports)
    {
        parent::__construct($lookups);
    }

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

    protected function hasStatus(): bool
    {
        return false;
    }

    protected function tableRows(CaseStudyReportFilters $filters): array
    {
        return $this->reports->tableRows($filters);
    }
}
