<?php

namespace App\Services\SheetCheck;

/** Finds the row that heads the table among the first rows of a sheet. */
final class SheetHeaderRowDetector
{
    private const SCAN_ROWS = 30;

    private const NAME_WORDS = ['اسم', 'الاسم'];

    public function __construct(
        private readonly SheetHeadingParser $headings,
        private readonly SheetHeaderDetector $headers,
    ) {}

    /** The Excel row number of the header, or null when the sheet has none. */
    public function headerRow(RawSheet $sheet, SheetProfileColumns $profile): ?int
    {
        $top = array_slice($sheet->rows, 0, self::SCAN_ROWS, true);
        if ($profile->isList()) {
            $top = array_filter($top, fn (array $cells): bool => ! $this->holdsLongNumber($cells));
        }
        $usual = $this->firstRow($top, fn (array $cells): bool => array_any($cells, $this->headers->isUsual(...)));
        $named = $profile->isList() ? $this->namedRow($top, $profile) : null;
        if ($named !== null && ($usual === null || $this->headsBefore($named, $usual, $top, $profile))) {
            return $named;
        }

        return $usual ?? $this->firstRow($top, fn (array $cells): bool => $this->countHeaderWords($cells, $profile) >= 2);
    }

    /**
     * @param  array<int, list<mixed>>  $rows
     * @param  callable(list<mixed>): bool  $accepts
     */
    private function firstRow(array $rows, callable $accepts): ?int
    {
        foreach ($rows as $number => $cells) {
            if ($accepts($cells)) {
                return $number;
            }
        }

        return null;
    }

    /**
     * An ID or a phone makes a row of data of it, although «هوية» may stand there as the kind of a document.
     *
     * @param  list<mixed>  $cells
     */
    private function holdsLongNumber(array $cells): bool
    {
        return array_any($cells, fn (mixed $cell): bool => preg_match('/^\d{7,}$/', $this->headings->key($cell)) === 1);
    }

    /**
     * The row of a saved list that heads its names. «المحافظة: السهل» above a table is a form and heads nothing.
     *
     * @param  array<int, list<mixed>>  $top
     */
    private function namedRow(array $top, SheetProfileColumns $profile): ?int
    {
        $rows = array_filter($top, fn (array $cells): bool => ! array_any(
            $cells,
            fn (mixed $cell): bool => str_ends_with($this->headings->shown($cell), ':'),
        ));

        return $this->firstRow($rows, fn (array $cells): bool => $this->countHeaderWords($cells, $profile) >= 2 && $this->nameHeadings($cells, $profile) !== [])
            ?? $this->firstRow($rows, fn (array $cells): bool => $this->headsNamesOnly($cells, $profile));
    }

    /**
     * A header that says nothing else the list takes, such as «اسم الشهيد | الحالة | السكن». Alone in its row the
     * heading must be a clear one, for a title says «اسم» too.
     *
     * @param  list<mixed>  $cells
     */
    private function headsNamesOnly(array $cells, SheetProfileColumns $profile): bool
    {
        $filled = array_filter($cells, fn (mixed $cell): bool => $this->headings->shown($cell) !== '');

        return $this->bestNameScore($cells, $profile) >= (count($filled) > 1 ? 1 : 3);
    }

    /**
     * Whether the row that heads the names stands before the usual one because that one belongs to something else: to a
     * second table, to signatures, or to what is told of the guardian below a common heading.
     *
     * @param  array<int, list<mixed>>  $top
     */
    private function headsBefore(int $named, int $usual, array $top, SheetProfileColumns $profile): bool
    {
        if ($named >= $usual) {
            return false;
        }
        $words = $this->countHeaderWords($top[$named], $profile);
        if ($words > $this->countHeaderWords($top[$usual], $profile)) {
            return true;
        }
        if ($usual > $named + 1) {
            return $this->bestNameScore($top[$named], $profile) >= 2;
        }

        return $words >= 2 && array_any(
            $this->nameHeadings($top[$named], $profile),
            fn (int $column): bool => $this->headings->shown($top[$usual][$column] ?? null) === '',
        );
    }

    /**
     * The highest score among the cells that say «اسم», 0 without one.
     *
     * @param  list<mixed>  $cells
     */
    private function bestNameScore(array $cells, SheetProfileColumns $profile): int
    {
        $scores = array_map(
            fn (int $column): int => $this->saysName($cells[$column]) ? $this->headers->nameScore($cells[$column], $profile) : 0,
            $this->nameHeadings($cells, $profile),
        );

        return max([0, ...$scores]);
    }

    /**
     * @param  list<mixed>  $cells
     * @return list<int> the columns whose cell heads names
     */
    private function nameHeadings(array $cells, SheetProfileColumns $profile): array
    {
        return array_keys(array_filter($cells, fn (mixed $cell): bool => $this->isNameHeading($cell, $profile)));
    }

    /** «أسماء» is also a first name and «شهيد» may stand in a column of its own, so a word alone counts with «ال» only. */
    private function isNameHeading(mixed $cell, SheetProfileColumns $profile): bool
    {
        $key = $this->headings->key($cell);
        $score = $this->headers->nameScore($cell, $profile);

        return $score > 0
            && ! $this->holdsDigit($key)
            && ($this->saysName($cell) || str_starts_with($key, 'ال') || ($score === 3 && $this->headings->saysName($key)));
    }

    /** @param  list<mixed>  $cells */
    private function countHeaderWords(array $cells, SheetProfileColumns $profile): int
    {
        return count(array_filter($cells, fn (mixed $cell): bool => $this->isHeaderWord($cell, $profile)));
    }

    /** A cell with digits is data or a title with a date, never a header. */
    private function isHeaderWord(mixed $cell, SheetProfileColumns $profile): bool
    {
        if ($this->holdsDigit($this->headings->key($cell))) {
            return false;
        }

        return $this->saysName($cell)
            || $this->headers->headsAnotherRole($cell, $profile)
            // A martyrs list takes only its own date column, but any date heading still shows where the header is.
            || ($profile->isList() && ($this->headers->saysDate($cell) || $this->isNameHeading($cell, $profile)));
    }

    private function saysName(mixed $cell): bool
    {
        return $this->headings->holds($this->headings->key($cell), self::NAME_WORDS);
    }

    private function holdsDigit(string $key): bool
    {
        return preg_match('/\d/', $key) === 1;
    }
}
