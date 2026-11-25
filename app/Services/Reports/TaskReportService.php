<?php

namespace App\Services\Reports;

use App\Repositories\Contracts\PersonReportRepository;
use App\Services\Lookups\LookupMapCache;

/** FR-RPT-04: people per main task (`org_task_id`), optionally inside one governorate. */
class TaskReportService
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
        /** @var list<array{org_task_id: ?int, total: int}> $rows */
        $rows = $this->cache->remember(
            'persons-tasks',
            $filters->toArray(),
            fn (): array => $this->people->taskCounts($filters->governorateId),
        );
        $names = $this->lookups->orgTasks();
        $nodes = array_map(fn (array $row): array => $this->nodes->leaf(
            (int) $row['org_task_id'],
            $names[$row['org_task_id']] ?? null,
            $row['total'],
            $this->links->persons(['org_task_id' => $row['org_task_id']] + $filters->searchQuery()),
        ), $rows);

        return [
            'total' => array_sum(array_column($rows, 'total')),
            'href' => $this->links->persons($filters->searchQuery()),
            'nodes' => $this->nodes->sorted($nodes),
        ];
    }
}
