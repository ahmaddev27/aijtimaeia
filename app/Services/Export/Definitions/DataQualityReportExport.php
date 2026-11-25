<?php

namespace App\Services\Export\Definitions;

use App\Enums\Permission;
use App\Services\Export\ExportCriteria;
use App\Services\Lookups\LookupMapCache;
use App\Services\Reports\DataQualityReportService;
use App\Services\Reports\PersonReportFilters;

/** ID statuses, review items by type and status, and unlinked values. Needs data_review.manage as the screen does. */
final class DataQualityReportExport extends PersonReportExport
{
    public const KEY = 'persons_quality';

    public function __construct(private readonly DataQualityReportService $report, LookupMapCache $lookups)
    {
        parent::__construct($lookups);
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function fileStem(): string
    {
        return 'persons-quality';
    }

    public function permissions(): array
    {
        return [Permission::ReportsExport->value, Permission::DataReviewManage->value];
    }

    /** The footnote of the page rides in the header, the only place the Excel and the PDF both print free lines. */
    public function filterLines(ExportCriteria $criteria): array
    {
        return [...parent::filterLines($criteria), (string) __('reports_persons.reviews_note')];
    }

    protected function filterKeys(): array
    {
        return ['governorate_id', 'type', 'status'];
    }

    protected function reportRows(PersonReportFilters $filters): iterable
    {
        $report = $this->report->report($filters);

        foreach ($report['id_statuses'] as $row) {
            yield [__('reports_persons.sections.id_status'), $row['name'], '', $row['total']];
        }

        foreach ($report['reviews'] as $review) {
            foreach ($review['statuses'] as $status) {
                yield [__('reports_persons.sections.reviews'), $review['name'], $status['name'], $status['total']];
            }
        }

        foreach ($report['unlinked'] as $row) {
            yield [__('reports_persons.sections.unlinked'), $row['name'], '', $row['total']];
        }
    }
}
