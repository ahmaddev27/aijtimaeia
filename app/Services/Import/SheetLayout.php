<?php

namespace App\Services\Import;

/**
 * What the detector learned about one sheet: where the header is and which column holds which field.
 */
final readonly class SheetLayout
{
    /**
     * @param  array<int, string>  $headerColumns  column index => field, resolved by the header text
     * @param  array<int, string>  $contentColumns  column index => field, resolved by the cells
     * @param  array<int, string>  $labels  column index => cell key (original header, or col_<n>)
     * @param  list<int>  $pendingColumns  titled columns that need the content classifier
     * @param  list<string>  $warnings  codes with sheet and column numbers, never cell values
     */
    public function __construct(
        public string $sheet,
        public int $headerRow,
        public ?string $topRowText,
        public array $headerColumns,
        public array $labels,
        public array $pendingColumns = [],
        public array $contentColumns = [],
        public array $warnings = [],
    ) {}

    /** @return array<int, string> */
    public function fieldColumns(): array
    {
        return $this->headerColumns + $this->contentColumns;
    }

    public function hasField(string $field): bool
    {
        return in_array($field, $this->fieldColumns(), true);
    }

    /**
     * @param  array<int, string>  $contentColumns
     * @param  array<int, string>  $labels
     * @param  list<string>  $warnings
     */
    public function withContent(array $contentColumns, array $labels, array $warnings): self
    {
        return new self(
            $this->sheet, $this->headerRow, $this->topRowText, $this->headerColumns,
            $labels + $this->labels, [], $contentColumns, [...$this->warnings, ...$warnings],
        );
    }
}
