<?php

namespace App\Services\Export;

use App\Support\MinorUnits;

/**
 * The opt-in colours of one export (see HasTableStyle): the header, a style per data column, a style per column of the
 * total rows, a text colour for zero amounts in chosen columns, and the border colour. An export that does not
 * return one keeps the shared look of config/export.php byte for byte. The same object colours the Excel file and the
 * PDF, so the two never drift apart.
 */
final readonly class TableStyle
{
    /**
     * @param  array<int, CellStyle>  $columns  by zero-based column; a column not listed uses the shared default
     * @param  array<int, CellStyle>  $totalColumns  by zero-based column, for the total rows
     * @param  array<int, string>  $zeroColors  zero-based column => text colour of a zero amount (data rows only)
     */
    public function __construct(
        public CellStyle $header,
        public array $columns = [],
        public CellStyle $totalDefault = new CellStyle(bold: true),
        public array $totalColumns = [],
        public array $zeroColors = [],
        public ?string $borderColor = null,
    ) {}

    public function column(int $index): CellStyle
    {
        return $this->columns[$index] ?? new CellStyle;
    }

    public function totalColumn(int $index): CellStyle
    {
        return $this->totalColumns[$index] ?? $this->totalDefault;
    }

    /** The colour a data cell's text gets because its amount is zero, or null. */
    public function zeroColor(int $index, mixed $value): ?string
    {
        $color = $this->zeroColors[$index] ?? null;

        return $color !== null && is_string($value) && preg_match('/^-?\d+(\.\d+)?$/', $value) === 1 && MinorUnits::fromDecimal($value) === 0
            ? $color
            : null;
    }

    /** The `style` attribute of a header cell in the PDF, with its leading space; empty when nothing is set. */
    public function headerAttribute(): string
    {
        return $this->attribute($this->header);
    }

    /** The `style` attribute of a data cell in the PDF: its column's look and, for a zero amount, the zero colour. */
    public function dataAttribute(int $index, mixed $value): string
    {
        return $this->attribute($this->column($index), $this->zeroColor($index, $value));
    }

    public function totalAttribute(int $index): string
    {
        return $this->attribute($this->totalColumn($index));
    }

    private function attribute(CellStyle $look, ?string $textColor = null): string
    {
        $parts = array_filter([
            $look->fill === null ? null : 'background-color: #'.$look->fill,
            ($textColor ?? $look->color) === null ? null : 'color: #'.($textColor ?? $look->color),
            $look->bold ? 'font-weight: bold' : null,
            $this->borderColor === null ? null : 'border: 1px solid #'.$this->borderColor,
        ]);

        return $parts === [] ? '' : ' style="'.implode('; ', $parts).'"';
    }
}
