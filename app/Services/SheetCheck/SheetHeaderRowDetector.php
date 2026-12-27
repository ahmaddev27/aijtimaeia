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

            return $this->listRow($sheet->rows, $top, $profile) ?? $this->rowOfWords($top, $profile);
        }

        return $this->usualRow($top) ?? $this->rowOfWords($top, $profile);
    }

    /** @param  array<int, list<mixed>>  $rows */
    private function usualRow(array $rows): ?int
    {
        return $this->firstRow($rows, fn (array $cells): bool => array_any($cells, $this->headers->isUsual(...)));
    }

    /** @param  array<int, list<mixed>>  $rows */
    private function rowOfWords(array $rows, SheetProfileColumns $profile): ?int
    {
        return $this->firstRow($rows, fn (array $cells): bool => $this->countHeaderWords($cells, $profile) >= 2);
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
     * The row of a saved list that heads its names. Forms, contacts and signatures may stand around it.
     *
     * @param  array<int, list<mixed>>  $rows  the whole sheet
     * @param  array<int, list<mixed>>  $top  the rows among which the header is looked for
     */
    private function listRow(array $rows, array $top, SheetProfileColumns $profile): ?int
    {
        // «المحافظة:» beside its value is a form and heads nothing.
        $tables = array_filter($top, fn (array $cells): bool => ! array_any(
            $cells,
            fn (mixed $cell): bool => str_ends_with($this->headings->shown($cell), ':'),
        ));
        $usual = $this->usualRow($tables) ?? $this->usualRow($top);
        $named = $this->namedRow($tables, $profile);

        return $named !== null && ($usual === null || $this->headsBefore($named, $usual, $rows, $profile)) ? $named : $usual;
    }

    /**
     * «الأطفال | محافظة السهل» in the first row of data reads like a header too, so a row that heads names without
     * saying «اسم» gives way to one above it that says it.
     *
     * @param  array<int, list<mixed>>  $tables
     */
    private function namedRow(array $tables, SheetProfileColumns $profile): ?int
    {
        $row = $this->firstRow($tables, fn (array $cells): bool => $this->countHeaderWords($cells, $profile) >= 2 && $this->nameHeadings($cells, $profile) !== []);
        $namesOnly = $this->firstRow($tables, fn (array $cells): bool => $this->headsNamesOnly($cells, $profile));
        if ($row === null || $namesOnly === null) {
            return $row ?? $namesOnly;
        }

        return $namesOnly < $row && ! array_any($tables[$row], $this->saysName(...)) ? $namesOnly : $row;
    }

    /**
     * A header that says nothing else the list takes, such as «اسم الشهيد | الحالة | السكن». Alone in its row it
     * would be taken from a title, which says «اسم» too.
     *
     * @param  list<mixed>  $cells
     */
    private function headsNamesOnly(array $cells, SheetProfileColumns $profile): bool
    {
        return $this->countFilled($cells) > 1 && $this->bestNameScore($cells, $profile) >= 1;
    }

    /**
     * Whether the row that heads the names comes before the usual one because that one belongs to something else: to what
     * is told of the guardian below a common heading, or to a table that is no longer than the first, such as signatures.
     *
     * @param  array<int, list<mixed>>  $rows
     */
    private function headsBefore(int $named, int $usual, array $rows, SheetProfileColumns $profile): bool
    {
        if ($named >= $usual) {
            return false;
        }
        if ($usual === $named + 1) {
            // «ولي الأمر (الاسم والهوية)» is the common heading itself: what stands below it is his.
            $listed = $this->headers->about($rows[$named][$this->nameHeadings($rows[$named], $profile)[0] ?? 0] ?? null, $profile);
            $words = array_filter($rows[$named], fn (mixed $cell): bool => $this->isHeaderWord($cell, $profile)
                && $this->headers->nameScore($cell, $listed) !== -1);

            return count($words) >= 2
                && array_all(array_keys($words), fn (int $column): bool => $this->headings->shown($rows[$usual][$column] ?? null) === '');
        }
        $between = array_filter(array_keys($rows), fn (int $number): bool => $number > $named && $number < $usual);
        $after = array_filter(array_keys($rows), fn (int $number): bool => $number > $usual);

        return count($between) >= count($after);
    }

    /** @param  list<mixed>  $cells */
    private function countFilled(array $cells): int
    {
        return count(array_filter($cells, fn (mixed $cell): bool => $this->headings->shown($cell) !== ''));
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
            && ! $this->holdsValue($cell, $profile)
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
        if ($this->holdsDigit($this->headings->key($cell)) || $this->holdsValue($cell, $profile)) {
            return false;
        }

        return $this->saysName($cell)
            || $this->headers->headsAnotherRole($cell, $profile)
            // A date of birth is never the date of a list, but it still shows where the header is.
            || ($profile->isList() && ($this->headers->saysDate($cell) || $this->isNameHeading($cell, $profile)));
    }

    private function saysName(mixed $cell): bool
    {
        return $this->headings->holds($this->headings->key($cell), self::NAME_WORDS);
    }

    /** «اسم المشرف: سامر خالد» above a list is a form line in one cell. */
    private function holdsValue(mixed $cell, SheetProfileColumns $profile): bool
    {
        return $profile->isList() && preg_match('/:\s*\S/u', $this->headings->shown($cell)) === 1;
    }

    private function holdsDigit(string $key): bool
    {
        return preg_match('/\d/', $key) === 1;
    }
}
