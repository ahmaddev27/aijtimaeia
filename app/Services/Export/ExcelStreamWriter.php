<?php

namespace App\Services\Export;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderName;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\BorderStyle;
use OpenSpout\Common\Entity\Style\BorderWidth;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * The shared Excel export: an RTL sheet whose first row is the yellow column header, followed by the data rows, with no
 * information block above them. Every export gets the same look from here (config/export.php): one font and size,
 * everything centred on both axes, a thin black border on every table cell, the header bold on a yellow fill and frozen,
 * and a width per column picked from its key. Never restyle per export.
 *
 * It writes straight to the output stream; OpenSpout's own scratch files live in the system temp folder,
 * never under storage/.
 */
class ExcelStreamWriter
{
    /**
     * @param  list<string>  $columns  column headings
     * @param  list<string>  $columnKeys  the column keys of the definition, one per heading; they pick the widths
     * @param  iterable<list<scalar|null>>  $rows
     * @param  list<int>  $textColumns  zero-based columns kept as text (national ID, phone): the leading zero survives
     * @param  TableStyle|null  $style  the opt-in colours of a coloured export; null keeps the shared look
     * @param  int  $totalRows  how many of the last rows are total rows (they get the style's total look)
     * @param  string|null  $sheetName  the name of the worksheet (HasSheetName); null keeps the default one
     * @return int the number of data rows written
     */
    public function write(string $output, array $columns, array $columnKeys, iterable $rows, array $textColumns = [], ?TableStyle $style = null, int $totalRows = 0, ?string $sheetName = null): int
    {
        $writer = new Writer($this->options($columnKeys, $style?->borderColor));
        $writer->openToFile($output);
        $sheetName === null || $writer->getCurrentSheet()->setName($sheetName);
        $writer->getCurrentSheet()->setSheetView((new SheetView)->withRightToLeft(true)->withFreezeRow(2));

        $count = $style === null
            ? $this->writeTable($writer, $columns, $rows, $textColumns)
            : $this->writeStyledTable($writer, $columns, [...$rows], $textColumns, $style, $totalRows);

        $writer->close();

        return $count;
    }

    /**
     * A workbook of several sheets, each styled exactly like a single-sheet export. Rows are pulled one sheet after
     * the other, so memory stays flat whatever the sheet sizes.
     *
     * @param  list<ExportSheet>  $sheets
     * @return array<string, int> the data rows written, by sheet key
     */
    public function writeSheets(string $output, array $sheets): array
    {
        $writer = new Writer(new Options(FALLBACK_STYLE: $this->baseStyle()));
        $writer->openToFile($output);
        $counts = [];

        foreach ($sheets as $index => $sheet) {
            $this->startSheet($writer, $sheet, $index === 0);
            $counts[$sheet->key] = $this->writeTable($writer, $sheet->columns, $sheet->rows, $sheet->textColumns);
        }

        $writer->close();

        return $counts;
    }

    private function startSheet(Writer $writer, ExportSheet $sheet, bool $first): void
    {
        $current = $first ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
        $current->setName($sheet->name);
        $current->setSheetView((new SheetView)->withRightToLeft(true)->withFreezeRow(2));

        foreach ($sheet->columnKeys as $index => $key) {
            $current->setColumnWidth($this->widthOf($key), $index + 1);
        }
    }

    /**
     * @param  list<string>  $columns
     * @param  iterable<list<scalar|null>>  $rows
     * @param  list<int>  $textColumns
     */
    private function writeTable(Writer $writer, array $columns, iterable $rows, array $textColumns): int
    {
        $writer->addRow(Row::fromValuesWithStyle($columns, $this->headerStyle()));

        $plainStyle = $this->baseStyle();
        $textStyle = $plainStyle->withFormat('@');
        $textLookup = array_flip($textColumns);
        $count = 0;
        foreach ($rows as $row) {
            $writer->addRow($this->dataRow($row, $textLookup, $plainStyle, $textStyle));
            $count++;
        }

        return $count;
    }

    /**
     * A coloured table (HasTableStyle): the same cells as writeTable(), with the fill, the text colour and the bold of
     * the style. A data row of a column with a zero colour turns its zero amounts to that colour.
     *
     * @param  list<string>  $columns
     * @param  list<list<scalar|null>>  $rows
     * @param  list<int>  $textColumns
     */
    private function writeStyledTable(Writer $writer, array $columns, array $rows, array $textColumns, TableStyle $style, int $totalRows): int
    {
        $base = $this->baseStyle($style->borderColor);
        $writer->addRow(Row::fromValuesWithStyle($columns, $this->colored($base, $style->header)->withFontBold(true)));

        $dataCount = count($rows) - $totalRows;
        foreach ($rows as $position => $row) {
            $writer->addRow($this->styledRow($row, $position >= $dataCount, $base, $style, array_flip($textColumns)));
        }

        return $dataCount;
    }

    /**
     * @param  list<scalar|null>  $row
     * @param  array<int, int>  $textColumns
     */
    private function styledRow(array $row, bool $isTotal, Style $base, TableStyle $style, array $textColumns): Row
    {
        $cells = [];
        foreach ($row as $index => $value) {
            $cellStyle = $this->colored($base, $isTotal ? $style->totalColumn($index) : $style->column($index));
            $isTotal || $cellStyle = $this->withZeroColor($cellStyle, $style->zeroColor($index, $value));
            $cells[] = $this->cell($value, isset($textColumns[$index]), $cellStyle, $cellStyle->withFormat('@'));
        }

        return new Row($cells);
    }

    private function colored(Style $base, CellStyle $look): Style
    {
        $style = $look->bold ? $base->withFontBold(true) : $base;
        $look->fill === null || $style = $style->withBackgroundColor($look->fill);
        $look->color === null || $style = $style->withFontColor($look->color);

        return $style;
    }

    private function withZeroColor(Style $style, ?string $color): Style
    {
        return $color === null ? $style : $style->withFontColor($color);
    }

    /**
     * A cell that Excel could take for a formula (a string starting with `=`, `+`, `-` or `@`, or a tab or return) is
     * written as an explicit text cell, so a value typed into the system never runs as a formula (FR-EXP-05).
     *
     * @param  list<scalar|null>  $row
     * @param  array<int, int>  $textColumns  the text columns as keys
     */
    private function dataRow(array $row, array $textColumns, Style $plainStyle, Style $textStyle): Row
    {
        $cells = [];
        foreach ($row as $index => $value) {
            $cells[] = $this->cell($value, isset($textColumns[$index]), $plainStyle, $textStyle);
        }

        return new Row($cells);
    }

    /** OpenSpout turns a string that starts with `=` into a formula cell, so those are built as string cells here. */
    private function cell(mixed $value, bool $isTextColumn, Style $plainStyle, Style $textStyle): Cell
    {
        if (self::startsLikeFormula($value)) {
            return new StringCell($value, $textStyle);
        }

        if ($isTextColumn) {
            return Cell::fromValue($value === null ? null : (string) $value, $textStyle);
        }

        return Cell::fromValue($value, $plainStyle);
    }

    private static function startsLikeFormula(mixed $value): bool
    {
        return is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true);
    }

    /**
     * @param  list<string>  $columnKeys
     */
    private function options(array $columnKeys, ?string $borderColor = null): Options
    {
        $options = new Options(FALLBACK_STYLE: $this->baseStyle($borderColor));
        foreach ($columnKeys as $index => $key) {
            $options->setColumnWidth($this->widthOf($key), $index + 1);
        }

        return $options;
    }

    /** Text columns are wide, the medium ones fit a lookup name or a date with its time, anything else is short. */
    private function widthOf(string $columnKey): float
    {
        $kinds = (array) config('export.excel.column_kinds');

        return (float) config('export.excel.column_widths.'.($kinds[$columnKey] ?? 'short'));
    }

    private function baseStyle(?string $borderColor = null): Style
    {
        return new Style(
            fontSize: (int) config('export.excel.font_size'),
            fontName: (string) config('export.excel.font_name'),
            cellAlignment: CellAlignment::CENTER,
            cellVerticalAlignment: CellVerticalAlignment::CENTER,
            border: $this->border($borderColor),
        );
    }

    private function border(?string $borderColor = null): Border
    {
        $color = $borderColor ?? (string) config('export.excel.border_color');
        $sides = [BorderName::TOP, BorderName::RIGHT, BorderName::BOTTOM, BorderName::LEFT];

        return new Border(...array_map(
            fn (BorderName $side): BorderPart => new BorderPart($side, $color, BorderWidth::THIN, BorderStyle::SOLID),
            $sides,
        ));
    }

    private function headerStyle(): Style
    {
        return $this->baseStyle()
            ->withFontBold(true)
            ->withBackgroundColor((string) config('export.excel.header_fill'));
    }
}
