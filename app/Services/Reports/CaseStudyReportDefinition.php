<?php

namespace App\Services\Reports;

use App\Enums\Permission;
use App\Models\User;
use App\Services\Export\ExportCriteria;
use App\Services\Export\ExportDefinition;

/**
 * What the case-study and disbursement exports share: the filters, the permissions, the header lines and the PDF.
 * The tables hold the report's own lines, totals per currency included, so a file always matches the page.
 */
abstract class CaseStudyReportDefinition implements ExportDefinition
{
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

    /** @return array<string, string> the Arabic name of every filter this table can use, the one the filter screen already shows */
    public function filterLabels(): array
    {
        return (array) __('reports_cases.attributes');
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
