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
     * @return int the number of data rows written
     */
    public function write(string $output, array $columns, array $columnKeys, iterable $rows, array $textColumns = []): int
    {
        $writer = new Writer($this->options($columnKeys));
        $writer->openToFile($output);
        $writer->getCurrentSheet()->setSheetView((new SheetView)->withRightToLeft(true)->withFreezeRow(2));

        $count = $this->writeTable($writer, $columns, $rows, $textColumns);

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
    private function options(array $columnKeys): Options
    {
        $options = new Options(FALLBACK_STYLE: $this->baseStyle());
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

    private function baseStyle(): Style
    {
        return new Style(
            fontSize: (int) config('export.excel.font_size'),
            fontName: (string) config('export.excel.font_name'),
            cellAlignment: CellAlignment::CENTER,
            cellVerticalAlignment: CellVerticalAlignment::CENTER,
            border: $this->border(),
        );
    }

    private function border(): Border
    {
        $color = (string) config('export.excel.border_color');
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
