<?php

namespace App\Services\Export\Definitions;

use App\Services\Lookups\LookupMapCache;
use App\Services\Reports\ListReportService;
use App\Services\Reports\PersonReportFilters;

/** The leadership body, its committees and the allowance list. The lists overlap, so there is no total row. */
final class ListReportExport extends PersonReportExport
{
    public const KEY = 'persons_lists';

    public function __construct(private readonly ListReportService $report, LookupMapCache $lookups)
    {
        parent::__construct($lookups);
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function fileStem(): string
    {
        return 'persons-lists';
    }

    protected function filterKeys(): array
    {
        return ['list', 'committee_id', 'governorate_id'];
    }

    protected function reportRows(PersonReportFilters $filters): iterable
    {
        $report = $this->report->report($filters);
        $none = '';

        foreach (['leadership', 'allowance'] as $list) {
            if ($report[$list] !== null) {
                yield [$report[$list]['name'], $none, $report[$list]['total']];
            }
        }

        foreach ($report['committees'] as $committee) {
            yield [__('reports_persons.committees'), $committee['name'], $committee['total']];
        }
    }
}
