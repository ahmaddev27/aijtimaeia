<?php

namespace App\Services\Export;

use Carbon\CarbonInterface;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * The shared Excel export: an RTL sheet whose header names the table, the filters in use, the exporter and the
 * time, followed by the data rows. Every export gets the same look from here (config/export.php): one font and
 * size, everything centred on both axes, the column headings bold on a yellow fill. Never restyle per export.
 *
 * It writes straight to the output stream; OpenSpout's own scratch files live in the system temp folder,
 * never under storage/.
 */
class ExcelStreamWriter
{
    /**
     * @param  list<string>  $filterLines  one human line per filter in use
     * @param  list<string>  $columns  column headings
     * @param  iterable<list<scalar|null>>  $rows
     * @param  list<int>  $textColumns  zero-based columns kept as text (national ID, phone): the leading zero survives
     * @return int the number of data rows written
     */
    public function write(
        string $output,
        string $tableTitle,
        array $filterLines,
        string $exporter,
        CarbonInterface $at,
        array $columns,
        iterable $rows,
        array $textColumns = [],
    ): int {
        $writer = new Writer($this->options($columns));
        $writer->openToFile($output);
        $writer->getCurrentSheet()->setSheetView((new SheetView)->withRightToLeft(true));

        $this->writeHeader($writer, $tableTitle, $filterLines, $exporter, $at);
        $writer->addRow(Row::fromValuesWithStyle($columns, $this->headerStyle()));

        $textStyle = $this->baseStyle()->withFormat('@');
        $count = 0;
        foreach ($rows as $row) {
            $writer->addRow($this->dataRow($row, $textColumns, $textStyle));
            $count++;
        }

        $writer->close();

        return $count;
    }

    /**
     * @param  list<string>  $filterLines
     */
    private function writeHeader(Writer $writer, string $tableTitle, array $filterLines, string $exporter, CarbonInterface $at): void
    {
        $writer->addRow(Row::fromValues([__('export.table').': '.$tableTitle]));
        $writer->addRow(Row::fromValues([__('export.filters').': '.($filterLines === [] ? __('export.no_filters') : implode(' | ', $filterLines))]));
        $writer->addRow(Row::fromValues([__('export.exported_by').': '.$exporter]));
        $writer->addRow(Row::fromValues([__('export.exported_at').': '.$at->format('Y-m-d H:i')]));
        $writer->addRow(Row::fromValues([]));
    }

    /**
     * @param  list<scalar|null>  $row
     * @param  list<int>  $textColumns
     */
    private function dataRow(array $row, array $textColumns, Style $textStyle): Row
    {
        if ($textColumns === []) {
            return Row::fromValues($row);
        }

        $styles = [];
        foreach ($textColumns as $index) {
            if (isset($row[$index])) {
                $row[$index] = (string) $row[$index];
            }
            $styles[$index] = $textStyle;
        }

        return Row::fromValuesWithStyles($row, $styles);
    }

    /**
     * @param  list<string>  $columns
     */
    private function options(array $columns): Options
    {
        $options = new Options(FALLBACK_STYLE: $this->baseStyle());
        $min = (float) config('export.excel.min_column_width');
        $max = (float) config('export.excel.max_column_width');
        foreach ($columns as $index => $heading) {
            $options->setColumnWidth(min($max, max($min, mb_strlen($heading) * 2.0 + 6)), $index + 1);
        }

        return $options;
    }

    private function baseStyle(): Style
    {
        return new Style(
            fontSize: (int) config('export.excel.font_size'),
            fontName: (string) config('export.excel.font_name'),
            cellAlignment: CellAlignment::CENTER,
            cellVerticalAlignment: CellVerticalAlignment::CENTER,
        );
    }

    private function headerStyle(): Style
    {
        return $this->baseStyle()
            ->withFontBold(true)
            ->withBackgroundColor((string) config('export.excel.header_fill'));
    }
}
