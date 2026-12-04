<?php

namespace App\Services\Export;

/** One sheet of a multi-sheet workbook: a heading row and lazily produced data rows, in the same shape as a single-sheet export. */
final readonly class ExportSheet
{
    /**
     * @param  string  $key  the audit key of the sheet's count
     * @param  string  $name  the Arabic tab name (31 characters at most, none of `: \ / ? * [ ]`)
     * @param  list<string>  $columns  column headings
     * @param  list<string>  $columnKeys  one per heading; they pick the widths
     * @param  iterable<list<scalar|null>>  $rows
     * @param  list<int>  $textColumns  zero-based columns kept as text
     */
    public function __construct(
        public string $key,
        public string $name,
        public array $columns,
        public array $columnKeys,
        public iterable $rows,
        public array $textColumns = [],
    ) {}
}
