<?php

namespace App\Services\Reports;

use App\Repositories\Contracts\PersonReportRepository;
use App\Services\Lookups\LookupMapCache;

/**
 * FR-RPT-03: people per governorate, then sector, then region. A person with no value at a level is counted
 * under an «unspecified» node of that level, so the grand total equals the number of people under the same filter.
 *
 * @phpstan-type Node array{id: int|null, name: string, total: int, href: string|null, children: list<array<string, mixed>>}
 */
class StructureReportService
{
    public function __construct(
        private readonly PersonReportRepository $people,
        private readonly ReportCache $cache,
        private readonly LookupMapCache $lookups,
        private readonly PersonReportLinks $links,
        private readonly ReportNodes $nodes,
    ) {}

    /** @return array{total: int, href: string|null, nodes: list<array<string, mixed>>} */
    public function report(PersonReportFilters $filters): array
    {
        /** @var list<array{governorate_id: ?int, sector_id: ?int, region_id: ?int, total: int}> $rows */
        $rows = $this->cache->remember(
            'persons-structure',
            $filters->toArray(),
            fn (): array => $this->people->structureCounts($filters->governorateId, $filters->sectorId),
        );

        return [
            'total' => array_sum(array_column($rows, 'total')),
            'href' => $this->links->persons(['governorate_id' => $filters->governorateId, 'sector_id' => $filters->sectorId]),
            'nodes' => $this->governorates($this->grouped($rows)),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<int, array<int, array<int, int>>> governorate => sector => region => people (0 stands for «unspecified»)
     */
    private function grouped(array $rows): array
    {
        $tree = [];

        foreach ($rows as $row) {
            $tree[(int) $row['governorate_id']][(int) $row['sector_id']][(int) $row['region_id']] = $row['total'];
        }

        return $tree;
    }

    /**
     * @param  array<int, array<int, array<int, int>>>  $tree
     * @return list<array<string, mixed>>
     */
    private function governorates(array $tree): array
    {
        $names = $this->lookups->governorates();
        $nodes = [];

        foreach ($tree as $governorate => $sectors) {
            $nodes[] = $this->nodes->make(
                $governorate, $names[$governorate] ?? null, $this->sectors($governorate, $sectors),
                $this->links->persons(['governorate_id' => $governorate ?: null]),
            );
        }

        return $this->nodes->sorted($nodes);
    }

    /**
     * @param  array<int, array<int, int>>  $sectors
     * @return list<array<string, mixed>>
     */
    private function sectors(int $governorate, array $sectors): array
    {
        $names = $this->lookups->sectors();
        $nodes = [];

        foreach ($sectors as $sector => $regions) {
            $nodes[] = $this->nodes->make(
                $sector, $names[$sector][0] ?? null, $this->regions($governorate, $sector, $regions),
                $governorate === 0 ? null : $this->links->persons(['governorate_id' => $governorate, 'sector_id' => $sector ?: null]),
            );
        }

        return $this->nodes->sorted($nodes);
    }

    /**
     * @param  array<int, int>  $regions
     * @return list<array<string, mixed>>
     */
    private function regions(int $governorate, int $sector, array $regions): array
    {
        $names = $this->lookups->regions();
        $nodes = [];

        foreach ($regions as $region => $total) {
            $nodes[] = $this->nodes->leaf(
                $region, $names[$region][0] ?? null, $total,
                $governorate === 0 || $sector === 0 ? null : $this->links->persons(['governorate_id' => $governorate, 'sector_id' => $sector, 'region_id' => $region ?: null]),
            );
        }

        return $this->nodes->sorted($nodes);
    }
}
