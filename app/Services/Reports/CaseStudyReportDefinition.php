<?php

namespace App\Services\Reports;

use App\Enums\Permission;
use App\Models\User;
use App\Services\Export\ExportCriteria;
use App\Services\Export\ExportDefinition;
use App\Services\Lookups\LookupMapCache;

/**
 * What the case-study and disbursement exports share: the filters, the permissions, the header lines and the PDF.
 * The tables hold the report's own lines, totals per currency included, so a file always matches the page.
 */
abstract class CaseStudyReportDefinition implements ExportDefinition
{
    public function __construct(private readonly LookupMapCache $lookups) {}

    /** Whether the report filters by the status of the study. */
    abstract protected function hasStatus(): bool;

    /** @return list<list<scalar|null>> */
    abstract protected function tableRows(CaseStudyReportFilters $filters): array;

    public function permissions(): array
    {
        return [Permission::ReportsView->value, Permission::ReportsExport->value];
    }

    public function supportsPdf(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return CaseStudyReportFilters::rules($this->hasStatus());
    }

    public function criteria(array $input, User $user): ExportCriteria
    {
        return $this->forFilters(CaseStudyReportFilters::fromInput($input));
    }

    public function forFilters(CaseStudyReportFilters $filters): ExportCriteria
    {
        return new ExportCriteria(query: $filters);
    }

    public function textColumns(ExportCriteria $criteria): array
    {
        return [];
    }

    public function filterLines(ExportCriteria $criteria): array
    {
        $filters = $this->filters($criteria);
        $lines = [__('reports_cases.filters.period', ['from' => $filters->from, 'to' => $filters->to])];

        $filters->governorateId === null || $lines[] = __('reports_cases.filters.governorate').': '.($this->lookups->governorates()[$filters->governorateId] ?? $filters->governorateId);
        $filters->status === null || $lines[] = __('reports_cases.filters.status').': '.$filters->status->label();
        $filters->currency === null || $lines[] = __('reports_cases.filters.currency').': '.$filters->currency->label();

        return $lines;
    }

    public function auditFilters(ExportCriteria $criteria): array
    {
        return $this->filters($criteria)->toArray();
    }

    public function rows(ExportCriteria $criteria): iterable
    {
        return $this->tableRows($this->filters($criteria));
    }

    public function count(ExportCriteria $criteria): int
    {
        return count($this->tableRows($this->filters($criteria)));
    }

    protected function filters(ExportCriteria $criteria): CaseStudyReportFilters
    {
        /** @var CaseStudyReportFilters */
        return $criteria->query;
    }
}
