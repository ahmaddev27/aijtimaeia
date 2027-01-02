<?php

namespace App\Services\Persons;

use App\Models\User;
use App\Repositories\Contracts\CouncilMemberRepository;
use App\Services\Lookups\LookupMapCache;
use App\Services\PersonSearchService;
use App\Services\Search\PersonColumns;
use App\Services\Search\PersonRowPresenter;
use App\Services\Search\PersonSearchCriteria;
use App\Services\Search\PersonSearchResult;
use App\Support\CouncilMembership;

/** What the results page needs besides the search itself: visible columns, lookups and shaped rows. */
class PersonIndexService
{
    public function __construct(
        private readonly PersonSearchService $search,
        private readonly ColumnPreferenceService $preferences,
        private readonly PersonRowPresenter $presenter,
        private readonly LookupMapCache $lookups,
        private readonly CouncilMemberRepository $councils,
    ) {}

    /** @return list<string> */
    public function visibleColumns(User $user): array
    {
        return $this->preferences->visibleFor($user);
    }

    /** @return list<array{key: string, label: string, required: bool}> */
    public function columnOptions(): array
    {
        return PersonColumns::options();
    }

    /** @return list<string> Columns the server may sort by (the search allow-list, shown as columns). */
    public function sortableColumns(): array
    {
        return array_values(array_intersect(PersonSearchCriteria::SORTS, PersonColumns::allowed()));
    }

    /**
     * @param  list<string>  $columns
     * @return array<string, mixed>
     */
    public function results(PersonSearchCriteria $criteria, array $columns): array
    {
        $result = $this->search->search($criteria)->toArray();
        $rows = in_array('org_task', $columns, true) ? $this->withCouncil($result['data']) : $result['data'];
        $result['data'] = $this->presenter->only($rows, $columns);

        return $result;
    }

    /**
     * One query for the whole page.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function withCouncil(array $rows): array
    {
        $titles = $this->councils->titlesOf(array_column($rows, 'id'));

        return array_map(fn (array $row): array => [
            ...$row,
            'org_task' => CouncilMembership::label($row['org_task'], $titles[$row['id']] ?? []),
        ], $rows);
    }

    /** @return array<string, mixed> The shape of a search that found nothing, for a query that was not searched. */
    public function noResults(PersonSearchCriteria $criteria): array
    {
        return PersonSearchResult::empty($criteria)->toArray();
    }

    /**
     * Lists for the cascading filters, as id/name pairs ordered by name.
     *
     * @return array{governorates: list<array>, sectors: list<array>, regions: list<array>, orgTasks: list<array>}
     */
    public function lookups(): array
    {
        return [
            'governorates' => $this->named($this->lookups->governorates()),
            'sectors' => $this->nested($this->lookups->sectors(), 'governorate_id'),
            'regions' => $this->nested($this->lookups->regions(), 'sector_id'),
            'orgTasks' => $this->named($this->lookups->orgTasks()),
        ];
    }

    /**
     * The committees a new role can be given, as id/name pairs ordered by name.
     *
     * @return list<array{id: int, name: string}>
     */
    public function committeeOptions(): array
    {
        return $this->named($this->lookups->activeCommittees());
    }

    /**
     * @param  array<int, string>  $names
     * @return list<array{id: int, name: string}>
     */
    private function named(array $names): array
    {
        $items = array_map(fn (int $id, string $name): array => ['id' => $id, 'name' => $name], array_keys($names), $names);

        return $this->byName($items);
    }

    /**
     * @param  array<int, array{0: string, 1: int}>  $rows
     * @return list<array<string, mixed>>
     */
    private function nested(array $rows, string $parentKey): array
    {
        $items = array_map(
            fn (int $id, array $row): array => ['id' => $id, 'name' => $row[0], $parentKey => $row[1]],
            array_keys($rows),
            $rows,
        );

        return $this->byName($items);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function byName(array $items): array
    {
        usort($items, fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $items;
    }
}
