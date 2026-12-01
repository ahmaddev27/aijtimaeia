<?php

namespace App\Services\Export\Definitions;

use App\Enums\Permission;
use App\Models\User;
use App\Services\Export\ExportCriteria;
use App\Services\Export\ExportDefinition;
use App\Services\Reports\PersonReportFilters;

/**
 * What the four persons reports share as exports (FR-RPT-03, FR-RPT-04, FR-RPT-07): the same filters as the screen,
 * the same cached numbers, flat rows, Excel and PDF. The counts carry no personal data.
 */
abstract class PersonReportExport implements ExportDefinition
{
    /** @return list<string> the filter parameters this report understands */
    abstract protected function filterKeys(): array;

    /** @return iterable<list<scalar|null>> */
    abstract protected function reportRows(PersonReportFilters $filters): iterable;

    public function title(): string
    {
        return (string) __("reports_persons.export.{$this->key()}.title");
    }

    public function permissions(): array
    {
        return [Permission::ReportsExport->value];
    }

    public function supportsPdf(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return array_intersect_key(PersonReportFilters::rules(), array_flip($this->filterKeys()));
    }

    public function criteria(array $input, User $user): ExportCriteria
    {
        return new ExportCriteria(query: PersonReportFilters::fromInput($input));
    }

    public function columns(ExportCriteria $criteria): array
    {
        return array_values((array) __("reports_persons.export.{$this->key()}.columns"));
    }

    public function columnKeys(ExportCriteria $criteria): array
    {
        return array_keys((array) __("reports_persons.export.{$this->key()}.columns"));
    }

    /** @return array<string, string> every column key the definition can write, with its Arabic heading */
    public function columnHeadings(): array
    {
        return (array) __("reports_persons.export.{$this->key()}.columns");
    }

    public function textColumns(ExportCriteria $criteria): array
    {
        return [];
    }

    /** @return array<string, string> the Arabic name of every filter this table can use, the one the filter screen already shows */
    public function filterLabels(): array
    {
        return (array) __('reports_persons.attributes');
    }

    public function auditFilters(ExportCriteria $criteria): array
    {
        return $this->filters($criteria)->toArray();
    }

    public function rows(ExportCriteria $criteria): iterable
    {
        return $this->reportRows($this->filters($criteria));
    }

    public function count(ExportCriteria $criteria): int
    {
        return iterator_count($this->rows($criteria));
    }

    protected function filters(ExportCriteria $criteria): PersonReportFilters
    {
        /** @var PersonReportFilters */
        return $criteria->query;
    }

    /**
     * The «total» row that ends a PDF and an Excel sheet of a report whose rows add up.
     *
     * @return list<list<scalar|null>>
     */
    protected function totalRow(int $total, int $columns): array
    {
        return [[__('reports_persons.total'), ...array_fill(0, $columns - 2, ''), $total]];
    }
}
