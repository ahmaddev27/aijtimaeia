<?php

namespace App\Services\Reports;

use App\Enums\IdStatus;

/**
 * The target of every number: the persons list (or the data-review list) that shows exactly the people counted.
 * A number with no matching filter on the search page has no link (null): "unspecified" rows, and a
 * valid-ID count, which the search page refuses to run without another filter.
 */
class PersonReportLinks
{
    /**
     * @param  array<string, int|string|null>  $query  the search page's filters
     */
    public function persons(array $query): ?string
    {
        $query = array_filter($query, fn (mixed $value): bool => $value !== null);

        return $query === [] || ! $this->hasIndexedFilter($query)
            ? null
            : route('persons.index', $query, absolute: false);
    }

    public function personsByIdStatus(IdStatus $status, PersonReportFilters $filters): ?string
    {
        return $this->persons(['id_status' => $status->value] + $filters->searchQuery());
    }

    public function reviews(string $type, string $status, PersonReportFilters $filters): ?string
    {
        // The review list has no governorate filter: a link would show more items than the number counts.
        return $filters->governorateId === null
            ? route('admin.data-reviews.index', ['type' => $type, 'status' => $status], absolute: false)
            : null;
    }

    /** @param  array<string, int|string>  $query */
    private function hasIndexedFilter(array $query): bool
    {
        $indexed = ['governorate_id', 'sector_id', 'region_id', 'org_task_id', 'committee_id', 'is_leadership', 'in_allowance_list'];

        return array_intersect_key($query, array_flip($indexed)) !== []
            || (isset($query['id_status']) && $query['id_status'] !== IdStatus::Valid->value);
    }
}
