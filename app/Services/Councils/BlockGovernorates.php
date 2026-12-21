<?php

namespace App\Services\Councils;

use App\Models\Person;

/**
 * The file is grouped by governorate, so the governorate of a row is the one of the registry people around it. A row has a
 * block governorate only when the nearest registry person above it and the nearest one below it agree.
 */
final class BlockGovernorates
{
    /**
     * @param  list<CouncilRow>  $rows
     * @param  array<string, Person>  $people  national id => person
     * @param  array<int, true>  $createdHere  people an earlier run of this list created: they never anchor a block
     * @param  array<int, Person>  $resolved  row index => the person the exact name and a phone or id already tied the row to; it anchors too
     * @param  array<int, string>  $verdicts  rows of a repeated id (skipped or sent through the name rules) never anchor by their id
     * @return list<array{0: ?int, 1: ?int}> for every row, in file order, the governorate of the nearest anchor above and below
     */
    public function neighbours(array $rows, array $people, array $createdHere = [], array $resolved = [], array $verdicts = []): array
    {
        $anchors = [];

        foreach ($rows as $index => $row) {
            $anchors[] = $this->governorateOf($resolved[$index] ?? ($row->validId() === null || isset($verdicts[$index]) ? null : ($people[$row->validId()] ?? null)), $createdHere);
        }

        $above = $this->nearest($anchors);
        $below = array_reverse($this->nearest(array_reverse($anchors)));

        return array_map(fn (int $index): array => [$above[$index], $below[$index]], array_keys($rows));
    }

    /**
     * The block governorate: the one both neighbours share.
     *
     * @param  array{0: ?int, 1: ?int}  $neighbours
     */
    public static function shared(array $neighbours): ?int
    {
        return $neighbours[0] !== null && $neighbours[0] === $neighbours[1] ? $neighbours[0] : null;
    }

    /** @param  array<int, true>  $createdHere */
    private function governorateOf(?Person $person, array $createdHere): ?int
    {
        return $person === null || $person->trashed() || isset($createdHere[$person->id]) || $person->governorate_id === null ? null : (int) $person->governorate_id;
    }

    /**
     * For every position, the governorate of the nearest anchor strictly before it.
     *
     * @param  list<?int>  $anchors
     * @return list<?int>
     */
    private function nearest(array $anchors): array
    {
        $last = null;
        $nearest = [];

        foreach ($anchors as $anchor) {
            $nearest[] = $last;
            $anchor === null || $last = $anchor;
        }

        return $nearest;
    }
}
