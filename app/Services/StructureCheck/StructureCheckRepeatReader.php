<?php

namespace App\Services\StructureCheck;

use App\Enums\StructureCheckStatus;
use App\Services\SavedLists\SavedListRepeatMatcher;

/**
 * Rows of one person: the same person of the registry or the same ID, and among those not in the structure the same
 * person as SavedListRepeatMatcher sees it. Rows that share any of these are one group, which keeps the work linear
 * even when one ID stands on thousands of rows.
 */
final class StructureCheckRepeatReader
{
    /** How many of the other rows are listed; the count is always the full one. */
    public const LISTED = 20;

    public function __construct(private readonly SavedListRepeatMatcher $repeats) {}

    /**
     * @param  list<StructureCheckRowVerdict>  $rows
     * @return list<StructureCheckRowVerdict> in the same order
     */
    public function mark(array $rows): array
    {
        foreach ($this->groups($this->keys($rows)) as $members) {
            if (count($members) < 2) {
                continue;
            }
            $first = array_map(fn (int $at): int => $rows[$at]->row->row, array_slice($members, 0, self::LISTED + 1));
            foreach ($members as $at) {
                $others = array_values(array_diff($first, [$rows[$at]->row->row]));
                $rows[$at] = $rows[$at]->repeating(array_slice($others, 0, self::LISTED), count($members) - 1);
            }
        }

        return array_values($rows);
    }

    /**
     * @param  list<StructureCheckRowVerdict>  $rows
     * @return array<int, list<string>> the identities of each row
     */
    private function keys(array $rows): array
    {
        $keys = [];
        $missing = [];
        foreach ($rows as $at => $row) {
            $keys[$at] = [
                ...($row->personId === null ? [] : ["p:{$row->personId}"]),
                ...($row->row->id === null ? [] : ["id:{$row->row->id}"]),
            ];
            if ($row->status === StructureCheckStatus::NotInStructure) {
                $missing[$at] = $row->row;
            }
        }
        foreach ($this->repeats->group($missing) as $at => $first) {
            if ($first !== null) {
                $keys[$at][] = "n:{$first}";
            }
        }

        return $keys;
    }

    /**
     * Union-find over the identities.
     *
     * @param  array<int, list<string>>  $keys
     * @return array<int, list<int>> the rows of each group, in their order
     */
    private function groups(array $keys): array
    {
        $parents = array_keys($keys);
        $owners = [];
        foreach ($keys as $at => $mine) {
            foreach ($mine as $key) {
                $owners[$key] ??= $at;
                $parents[$this->root($parents, $at)] = $this->root($parents, $owners[$key]);
            }
        }
        $groups = [];
        foreach (array_keys($keys) as $at) {
            $groups[$this->root($parents, $at)][] = $at;
        }

        return $groups;
    }

    /** @param  array<int, int>  $parents */
    private function root(array &$parents, int $at): int
    {
        while ($parents[$at] !== $at) {
            $parents[$at] = $parents[$parents[$at]];
            $at = $parents[$at];
        }

        return $at;
    }
}
