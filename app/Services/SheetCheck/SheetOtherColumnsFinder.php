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
     * A heading that says «اسم» is somebody however often a name comes back below it: one clerk writes the whole sheet.
     * Without such a heading places read like names too, so a column behind the listed name is none.
     *
     * @param  array<int, list<mixed>>  $rows
     * @param  list<mixed>  $header
     */
    private function writesOthers(int $column, int $listed, array $rows, array $header, SheetProfileColumns $profile): bool
    {
        $heading = $header[$column] ?? null;
        $key = $this->headings->key($heading);
        if (! $this->headings->saysName($key) && $this->headers->headsAnotherRole($heading, $profile)) {
            return false;
        }
        if ($column > $listed && $this->others->saysMother($key) && ! $this->goesOnWithMother($column, $listed, $header, $profile)) {
            return false;
        }
        $stats = $this->content->read($rows, $column, true);

        return match (true) {
            $this->others->names($key, $profile) => $this->content->holdsText($stats),
            $this->headers->nameScore($heading, $profile) !== 0 => $this->content->holdsNames($stats),
            default => $column < $listed && ! $this->headers->namesNobody($heading, $profile) && $this->content->looksLikeNames($stats),
        };
    }

    /**
     * The name of the mother tells who somebody is, so what stands behind it is still theirs, unless the sheet writes
     * an ID for each of them.
     *
     * @param  list<mixed>  $header
     */
    private function goesOnWithMother(int $mother, int $listed, array $header, SheetProfileColumns $profile): bool
    {
        $behind = array_slice($header, $mother + 1);
        if (array_any($behind, fn (mixed $cell): bool => $this->others->saysMothersId($this->headings->key($cell)))) {
            return true;
        }
        $between = array_slice($header, $listed + 1, $mother - $listed - 1);

        return array_any($between, fn (mixed $cell): bool => $this->headers->idScore($cell, $profile) >= 2)
            && array_any($behind, fn (mixed $cell): bool => $this->headers->idScore($cell, $profile) === 2);
    }
}
