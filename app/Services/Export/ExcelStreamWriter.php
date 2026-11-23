<?php

namespace App\Services\Export;

use Carbon\CarbonInterface;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * First version of the shared Excel export (unified in M7-01): an RTL sheet whose header names the table,
 * the filters in use, the exporter and the time, followed by the data rows.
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
    ): int {
        $writer = new Writer;
        $writer->openToFile($output);
        $writer->getCurrentSheet()->setSheetView((new SheetView)->withRightToLeft(true));

        $this->writeHeader($writer, $tableTitle, $filterLines, $exporter, $at);
        $writer->addRow(Row::fromValues($columns));

        $count = 0;
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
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
}
