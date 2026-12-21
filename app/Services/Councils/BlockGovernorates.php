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
     * @return list<?int> the block governorate of every row, in file order
     */
    public function forRows(array $rows, array $people): array
    {
        $anchors = array_map(fn (CouncilRow $row): ?int => $this->anchor($row, $people), $rows);
        $above = $this->nearest($anchors);
        $below = array_reverse($this->nearest(array_reverse($anchors)));
        $blocks = [];

        foreach (array_keys($rows) as $index) {
            $blocks[] = $above[$index] !== null && $above[$index] === $below[$index] ? $above[$index] : null;
        }

        return $blocks;
    }

    /** @param  array<string, Person>  $people */
    private function anchor(CouncilRow $row, array $people): ?int
    {
        $person = $row->validId() === null ? null : ($people[$row->validId()] ?? null);

        return $person === null || $person->trashed() ? null : $person->governorate_id;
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
