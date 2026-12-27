<?php

namespace App\Services\SavedLists;

use App\Repositories\Contracts\SavedListRepository;
use App\Services\SheetCheck\SheetCheckPresenter;

/** The only rule for «شهيد»: a person is one while a list of martyrs holds a row tied to them. */
class MartyrLookup
{
    public function __construct(private readonly SavedListRepository $lists) {}

    /**
     * Dates are d-m-Y and the person's is the earliest one any list gives.
     *
     * @return array{date: string|null, lists: list<array{id: int, row_id: int, name: string, date: string|null}>}|null null for anybody else
     */
    public function of(int $personId): ?array
    {
        $rows = $this->lists->martyrdomRows($personId);

        if ($rows === []) {
            return null;
        }

        return [
            'date' => $this->earliest($rows),
            'lists' => array_values(array_map(fn (array $rows): array => [
                'id' => $rows[0]['list_id'],
                'row_id' => $rows[0]['row_id'],
                'name' => $rows[0]['name'],
                'date' => $this->earliest($rows),
            ], $this->byList($rows))),
        ];
    }

    /**
     * @param  list<array{list_id: int, row_id: int, name: string, event_date: string|null}>  $rows
     * @return array<int, non-empty-list<array{list_id: int, row_id: int, name: string, event_date: string|null}>>
     */
    private function byList(array $rows): array
    {
        $lists = [];
        foreach ($rows as $row) {
            $lists[$row['list_id']][] = $row;
        }

        return $lists;
    }

    /** @param  list<array{event_date: string|null}>  $rows */
    private function earliest(array $rows): ?string
    {
        $dates = array_filter(array_column($rows, 'event_date'));

        return SheetCheckPresenter::day($dates === [] ? null : min($dates));
    }
}
