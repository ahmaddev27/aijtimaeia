<?php

namespace App\Services\Reports;

use App\Repositories\Contracts\PersonReportRepository;
use App\Services\Lookups\LookupMapCache;

/**
 * FR-RPT-04: the leadership body and its committees, and the allowance list with the secretaries.
 * Filters: which list, one committee, one governorate.
 */
class ListReportService
{
    public function __construct(
        private readonly PersonReportRepository $people,
        private readonly ReportCache $cache,
        private readonly LookupMapCache $lookups,
        private readonly PersonReportLinks $links,
        private readonly ReportNodes $nodes,
    ) {}

    /**
     * @return array{leadership: array<string, mixed>|null, committees: list<array<string, mixed>>, allowance: array<string, mixed>|null}
     */
    public function report(PersonReportFilters $filters): array
    {
        /** @var array{leadership: int, allowance: int, committees: array<int, int>} $counts */
        $counts = $this->cache->remember('persons-lists', $filters->toArray(), fn (): array => $this->counts($filters));
        $search = $filters->searchQuery();
        $names = $this->lookups->committees();
        $committees = [];

        foreach ($counts['committees'] as $id => $total) {
            $committees[] = $this->nodes->leaf($id, $names[$id] ?? null, $total, $this->links->persons(['committee_id' => $id] + $search));
        }

        return [
            'leadership' => $this->flag($filters, PersonReportFilters::LIST_LEADERSHIP, 'is_leadership', $counts['leadership']),
            'committees' => $this->nodes->sorted($committees),
            'allowance' => $this->flag($filters, PersonReportFilters::LIST_ALLOWANCE, 'in_allowance_list', $counts['allowance']),
        ];
    }

    /** @return array{leadership: int, allowance: int, committees: array<int, int>} */
    private function counts(PersonReportFilters $filters): array
    {
        $governorate = $filters->governorateId;
        $all = $filters->list === null && $filters->committeeId === null;
        $showsLeadership = $filters->list !== PersonReportFilters::LIST_ALLOWANCE;

        return [
            'leadership' => $all || $filters->list === PersonReportFilters::LIST_LEADERSHIP ? $this->people->leadershipCount($governorate) : 0,
            'allowance' => $all || $filters->list === PersonReportFilters::LIST_ALLOWANCE ? $this->people->allowanceCount($governorate) : 0,
            'committees' => $showsLeadership ? $this->people->committeeCounts($governorate, $filters->committeeId) : [],
        ];
    }

    /** @return array<string, mixed>|null null when the filters hide this list */
    private function flag(PersonReportFilters $filters, string $list, string $column, int $total): ?array
    {
        $hidden = ($filters->list !== null && $filters->list !== $list) || $filters->committeeId !== null;

        return $hidden ? null : [
            'name' => __("reports_persons.lists.{$list}"),
            'total' => $total,
            'href' => $this->links->persons([$column => 1] + $filters->searchQuery()),
        ];
    }
}
