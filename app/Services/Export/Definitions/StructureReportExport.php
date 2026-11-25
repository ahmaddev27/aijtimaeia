<?php

namespace App\Services\Export\Definitions;

use App\Services\Export\ExportCriteria;
use App\Services\Export\ProvidesTotals;
use App\Services\Lookups\LookupMapCache;
use App\Services\Reports\PersonReportFilters;
use App\Services\Reports\StructureReportService;

/** One row per region (with its governorate and sector), the people counted there, and a total row. */
final class StructureReportExport extends PersonReportExport implements ProvidesTotals
{
    public const KEY = 'persons_structure';

    public function __construct(private readonly StructureReportService $report, LookupMapCache $lookups)
    {
        parent::__construct($lookups);
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function fileStem(): string
    {
        return 'persons-structure';
    }

    public function totalRows(ExportCriteria $criteria): array
    {
        return $this->totalRow($this->report->report($this->filters($criteria))['total'], 4);
    }

    protected function filterKeys(): array
    {
        return ['governorate_id', 'sector_id'];
    }

    protected function reportRows(PersonReportFilters $filters): iterable
    {
        foreach ($this->report->report($filters)['nodes'] as $governorate) {
            foreach ($governorate['children'] as $sector) {
                foreach ($sector['children'] as $region) {
                    yield [$governorate['name'], $sector['name'], $region['name'], $region['total']];
                }
            }
        }
    }
}
