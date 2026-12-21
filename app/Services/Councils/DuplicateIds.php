<?php

namespace App\Services\Councils;

use App\Models\Person;

/**
 * Sorts the rows whose valid id appears more than once in the file. A row with the same name as an earlier row of its id is
 * a plain repeat. When different names share one id, only the row that matches the registry person of that id keeps it.
 */
final class DuplicateIds
{
    public const SKIP = 'skip';

    public const FALLBACK = 'fallback';

    /**
     * @param  list<CouncilRow>  $rows
     * @param  array<string, Person>  $people  national id => person
     * @return array<int, string> row index => SKIP or FALLBACK; rows that stay normal are absent
     */
    public function classify(array $rows, array $people): array
    {
        $groups = [];

        foreach ($rows as $index => $row) {
            $row->validId() === null || $groups[$row->validId()][] = $index;
        }

        $verdicts = [];

        foreach ($groups as $id => $indexes) {
            count($indexes) > 1 && $verdicts += $this->group($rows, $indexes, $people[$id] ?? null);
        }

        return $verdicts;
    }

    /**
     * @param  list<CouncilRow>  $rows
     * @param  list<int>  $indexes
     * @return array<int, string>
     */
    private function group(array $rows, array $indexes, ?Person $registered): array
    {
        $verdicts = [];
        $firsts = [];

        foreach ($indexes as $index) {
            isset($firsts[$rows[$index]->nameKey]) ? $verdicts[$index] = self::SKIP : $firsts[$rows[$index]->nameKey] = $index;
        }

        if (count($firsts) === 1) {
            return $verdicts;
        }

        $keeper = $registered === null || $registered->trashed() ? null : $this->matching($rows, array_values($firsts), $registered);

        foreach ($firsts as $index) {
            $index === $keeper || $verdicts[$index] = self::FALLBACK;
        }

        return $verdicts;
    }

    /**
     * @param  list<CouncilRow>  $rows
     * @param  list<int>  $indexes
     */
    private function matching(array $rows, array $indexes, Person $person): ?int
    {
        foreach ($indexes as $index) {
            if ($this->sameName($rows[$index]->nameKey, (string) $person->search_name)) {
                return $index;
            }
        }

        return null;
    }

    /** Equal names, or the same first and the same last word. */
    private function sameName(string $a, string $b): bool
    {
        if ($a === '' || $b === '') {
            return false;
        }

        $x = explode(' ', $a);
        $y = explode(' ', $b);

        return $a === $b || (count($x) > 1 && count($y) > 1 && $x[0] === $y[0] && end($x) === end($y));
    }
}
