<?php

namespace App\Services\Export\Definitions;

use App\Services\Export\ExportCriteria;
use App\Services\Export\ProvidesTotals;
use App\Services\Lookups\LookupMapCache;
use App\Services\Reports\PersonReportFilters;
use App\Services\Reports\TaskReportService;

/** One row per main task, and a total row. */
final class TaskReportExport extends PersonReportExport implements ProvidesTotals
{
    public const KEY = 'persons_tasks';

    public function __construct(private readonly TaskReportService $report, LookupMapCache $lookups)
    {
        parent::__construct($lookups);
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function fileStem(): string
    {
        return 'persons-tasks';
    }

    public function totalRows(ExportCriteria $criteria): array
    {
        return $this->totalRow($this->report->report($this->filters($criteria))['total'], 2);
    }

    protected function filterKeys(): array
    {
        return ['governorate_id'];
    }

    protected function reportRows(PersonReportFilters $filters): iterable
    {
        foreach ($this->report->report($filters)['nodes'] as $task) {
            yield [$task['name'], $task['total']];
        }
    }
}
