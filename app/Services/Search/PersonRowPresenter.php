<?php

namespace App\Services\Search;

/** Shapes result rows for the page: the row id plus the visible columns, nothing else. */
final class PersonRowPresenter
{
    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $columns
     * @return list<array<string, mixed>>
     */
    public function only(array $rows, array $columns): array
    {
        $keep = array_flip(['id', ...$columns]);

        return array_map(fn (array $row): array => array_intersect_key($row, $keep), $rows);
    }
}
