<?php

namespace App\Services\SheetCheck;

/** Finds whose names a saved list writes beside those of its own people: what stands behind them is not theirs. */
final class SheetOtherColumnsFinder
{
    public function __construct(
        private readonly SheetContentReader $content,
        private readonly SheetHeadingParser $headings,
        private readonly SheetHeaderDetector $headers,
        private readonly SheetOtherPersonDetector $others,
    ) {}

    /**
     * @param  int  $listed  the column of the listed people
     * @param  array<int, list<mixed>>  $rows  the sampled rows below the header
     * @param  list<mixed>  $header
     * @param  list<int>  $free
     */
    public function find(int $listed, array $rows, array $header, array $free, SheetProfileColumns $profile): SheetNameColumns
    {
        $others = array_values(array_filter(
            $free,
            fn (int $column): bool => $column !== $listed && $this->writesOthers($column, $listed, $rows, $header, $profile),
        ));
        $strangers = array_values(array_filter(
            $others,
            fn (int $column): bool => $this->others->saysStranger($this->headings->key($header[$column] ?? null), $profile),
        ));

        return new SheetNameColumns($listed, $others, $strangers);
    }

    /**
     * A heading that names somebody is enough, also above cells left empty or filled with first names: whoever they are,
     * the ID behind them is not the listed person's. One that only says «اسم» needs words below it. Without either, places
     * read like names too, so a column behind the listed name is none.
     *
     * @param  array<int, list<mixed>>  $rows
     * @param  list<mixed>  $header
     */
    private function writesOthers(int $column, int $listed, array $rows, array $header, SheetProfileColumns $profile): bool
    {
        $heading = $header[$column] ?? null;
        $key = $this->headings->key($heading);
        if ($column > $listed && $this->others->saysMother($key) && ! $this->goesOnWithMother($column, $header, $profile)) {
            return false;
        }
        $saysName = $this->headings->saysName($key);
        $stats = $this->content->read($rows, $column, true);

        return match (true) {
            $this->others->names($key, $profile) => ! $this->content->holdsNumbers($stats),
            ! $saysName && $this->headers->headsAnotherRole($heading, $profile), $this->headers->namesNobody($heading, $profile) => false,
            $this->headers->nameScore($heading, $profile) !== 0 => $saysName ? $this->content->holdsText($stats) : $this->content->holdsNames($stats),
            default => $column < $listed && $this->content->looksLikeNames($stats),
        };
    }

    /**
     * The name of the mother tells who somebody is, so what stands behind it is still theirs, unless the sheet writes
     * an ID for each of them.
     *
     * @param  list<mixed>  $header
     */
    private function goesOnWithMother(int $mother, array $header, SheetProfileColumns $profile): bool
    {
        $before = array_slice($header, 0, $mother);
        $behind = array_slice($header, $mother + 1);

        return array_any($behind, fn (mixed $cell): bool => $this->others->saysMothersId($this->headings->key($cell)))
            || (array_any($before, fn (mixed $cell): bool => $this->headers->idScore($cell, $profile) >= 1)
                && array_any($behind, fn (mixed $cell): bool => $this->headers->idScore($cell, $profile) === 2));
    }
}
