<?php

namespace App\Services\SheetCheck;

/** What was read from the upload: the worksheet that was taken, its columns and its people. Nothing of it is stored. */
final readonly class SheetFile
{
    public const MAX_PEOPLE = 5000;

    public const MAX_KILOBYTES = 5120;

    /** How many of the rows that are not people are listed; the count is always the full one. */
    public const MAX_IGNORED = 100;

    /**
     * @param  list<array{index: int, name: string, visible: bool}>  $sheets
     * @param  int  $sheet  index of the worksheet that was read
     * @param  list<string>  $otherSheets  the other visible worksheets that hold something: they were not checked
     * @param  list<SheetRow>  $rows
     * @param  list<array{row: int, text: string}>  $ignored  totals, signatures and titles, the first MAX_IGNORED
     */
    public function __construct(
        public array $sheets,
        public int $sheet,
        public array $otherSheets,
        public SheetColumns $columns,
        public array $rows,
        public array $ignored,
        public int $ignoredCount,
    ) {}
}
