<?php

namespace App\Services\SheetCheck;

/**
 * Tells the ID, name and serial columns by what their cells hold, with the header as the stronger hint.
 *
 * @phpstan-import-type ColumnStats from SheetContentReader
 */
final class SheetContentDetector
{
    public function __construct(
        private readonly SheetCellParser $cells,
        private readonly SheetContentReader $content,
        private readonly SheetHeadingParser $headings,
        private readonly SheetHeaderDetector $headers,
        private readonly SheetOtherPersonDetector $others,
    ) {}

    /**
     * @param  array<int, list<mixed>>  $rows  the sampled rows below the header
     * @param  list<mixed>  $header  cells of the header row, empty without one
     * @param  list<int>  $free  columns that may still be taken
     * @param  SheetNameColumns|null  $names  known for a saved list only: the ID nearest to the name wins there, not the fullest
     */
    public function idColumn(array $rows, array $header, array $free, SheetProfileColumns $profile, ?SheetNameColumns $names = null): ?int
    {
        $ranked = [];
        foreach ($free as $column) {
            $said = $this->headers->idScore($header[$column] ?? null, $profile);
            if ($said < 0) {
                continue;
            }
            $stats = $this->content->read($rows, $column);
            $score = $stats['filled'] > 0 && ! $this->content->readsAsPhones($stats, 0.8) ? $said : 0;
            $theirs = $score === 3 || $names === null || $names->standsWithListed($column);
            if ($theirs && ($score > 0 || $this->content->looksLikeIds($stats))) {
                $ranked[$column] = [$score, $names === null ? $stats['valid'] : -abs($column - $names->listed)];
            }
        }

        return $this->best($ranked);
    }

    /**
     * @param  array<int, list<mixed>>  $rows
     * @param  list<mixed>  $header
     * @param  list<int>  $free
     */
    public function nameColumn(array $rows, array $header, array $free, SheetProfileColumns $profile): ?int
    {
        $pool = [];
        foreach ($free as $column) {
            $heading = $header[$column] ?? null;
            $score = $this->headers->nameScore($heading, $profile);
            $stats = $this->content->read($rows, $column, $profile->isList());
            if ($score >= 0 && $this->mayHoldNames($score, $stats, $heading, $profile)) {
                $pool[$column] = [$score, $stats];
            }
        }

        return $this->nameOfAnother($pool, $rows, $header, $free, $profile)
            ?? ($pool === [] ? null : $this->best($this->rankNames($pool, $profile->isList())));
    }

    /**
     * @param  array<int, list<mixed>>  $rows  rows that hold a person
     * @param  list<mixed>  $header
     * @param  list<int>  $free
     */
    public function serialColumn(array $rows, array $header, array $free, SheetProfileColumns $profile): ?int
    {
        $ranked = [];
        foreach ($free as $column) {
            $numbers = $this->wholeNumbers($rows, $column);
            // A sheet sorted after numbering no longer counts up, so its header is enough.
            $byHeader = $numbers !== [] && $this->headers->matches('serial', $header[$column] ?? null, $profile);
            $countsUp = $this->countsUp($numbers);
            if ($byHeader || $countsUp) {
                $ranked[$column] = [(int) $byHeader, (int) $countsUp];
            }
        }

        return $this->best($ranked);
    }

    /** @param  ColumnStats  $stats */
    private function mayHoldNames(int $score, array $stats, mixed $heading, SheetProfileColumns $profile): bool
    {
        // «شهيد» may also head a column of yes and no, so without «اسم» it needs names below it.
        $clear = $score === 2 || ($score === 3 && $this->headings->saysName($this->headings->key($heading)));
        if (($clear && $stats['filled'] > 0) || ($score === 3 && $stats['nameLike'] > 0)) {
            return true;
        }
        // In a list «الاسم حسب الهوية» is a name although it says «الهوية».
        $trusted = $profile->isList() && $score > 0;

        return $this->content->looksLikeNames($stats)
            && ($trusted || (! $this->headers->headsAnotherRole($heading, $profile) && ! $this->headers->namesNobody($heading, $profile)));
    }

    /**
     * «اسم المستلم» or «اسم الزوج» heads the people of a list when no better heading follows: what else reads like names
     * there are places, statuses or the children of who heads it.
     *
     * @param  array<int, array{int, ColumnStats}>  $pool  column => header score and what it holds
     * @param  array<int, list<mixed>>  $rows
     * @param  list<mixed>  $header
     * @param  list<int>  $free
     */
    private function nameOfAnother(array $pool, array $rows, array $header, array $free, SheetProfileColumns $profile): ?int
    {
        if (! $profile->isList() || $profile->listed() !== null) {
            return null;
        }
        $keys = array_map($this->headings->key(...), $header);
        $column = array_find($free, fn (int $column): bool => $this->headings->saysName($keys[$column] ?? '')
            && $this->others->isAbout($keys[$column] ?? '', $profile)
            && $this->content->holdsNames($this->content->read($rows, $column, true)));
        if ($column === null) {
            return null;
        }

        return array_all($pool, fn (array $entry, int $other): bool => $other > $column
            && ($entry[0] === 0 || $this->others->saysChildrenOf($keys[$column] ?? '', $keys[$other] ?? ''))) ? $column : null;
    }

    /**
     * A side table fills far fewer rows than the list itself, so it is dropped before the ranking. A column that names
     * whom the list is about stays however little it is filled: beside it there may be a row for each child. A list
     * starts with its own people, so of two headers that say the same the first wins there, not the fuller one.
     *
     * @param  non-empty-array<int, array{int, ColumnStats}>  $pool
     * @return array<int, list<int|float>>
     */
    private function rankNames(array $pool, bool $list): array
    {
        $largest = max(array_map(fn (array $entry): int => $entry[1]['filled'], $pool));
        $ranked = [];
        foreach ($pool as $column => [$score, $stats]) {
            if ($score === 3 || 2 * $stats['filled'] >= $largest || ($list && $this->leadsFuller($column, $pool))) {
                $ranked[$column] = $list && $score > 0
                    ? [$score, -$column, 0]
                    : [$score, $stats['nameLike'], $stats['long'] / max(1, $stats['nameLike'])];
            }
        }

        return $ranked;
    }

    /**
     * Whether every fuller column stands behind this one and says less: the children behind a few parents.
     *
     * @param  non-empty-array<int, array{int, ColumnStats}>  $pool
     */
    private function leadsFuller(int $column, array $pool): bool
    {
        [$score, $stats] = $pool[$column];

        return array_all($pool, fn (array $entry, int $other): bool => $entry[1]['filled'] <= $stats['filled']
            || ($other > $column && $entry[0] < $score));
    }

    /**
     * The column with the highest scores, compared one after the other; the leftmost wins a tie.
     *
     * @param  array<int, list<int|float>>  $ranked
     */
    private function best(array $ranked): ?int
    {
        $winner = null;
        foreach ($ranked as $column => $scores) {
            if ($winner === null || $scores > $ranked[$winner]) {
                $winner = $column;
            }
        }

        return $winner;
    }

    /**
     * @param  array<int, list<mixed>>  $rows
     * @return list<int> the numbers of the column, none when too many filled cells hold something else
     */
    private function wholeNumbers(array $rows, int $column): array
    {
        $filled = 0;
        $numbers = [];
        foreach ($rows as $cells) {
            $text = $this->cells->text($cells[$column] ?? null);
            if ($text !== null) {
                $filled++;
                preg_match('/^\d{1,6}$/', $text) === 1 && $numbers[] = (int) $text;
            }
        }

        return count($numbers) < 0.8 * $filled ? [] : $numbers;
    }

    /** @param  list<int>  $numbers */
    private function countsUp(array $numbers): bool
    {
        if (count($numbers) < 2) {
            return false;
        }
        $steps = 0;
        for ($i = 1; $i < count($numbers); $i++) {
            $steps += (int) ($numbers[$i] - $numbers[$i - 1] === 1);
        }

        return $steps >= 0.8 * (count($numbers) - 1);
    }
}
