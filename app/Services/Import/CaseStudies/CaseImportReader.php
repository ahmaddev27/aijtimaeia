<?php

namespace App\Services\Import\CaseStudies;

use App\Support\ArabicNormalizer;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Reader\XLSX\Sheet;

/**
 * Reads the template sheet in streaming mode, straight from the path of the upload: nothing is copied or stored.
 * Empty rows are preserved by OpenSpout so the row numbers stay the Excel ones, and skipped here.
 */
class CaseImportReader
{
    /** @throws CaseImportFileException when the file cannot be read, has no rows, or has more than the limit */
    public function read(string $path): CaseImportSheet
    {
        $reader = new Reader(new Options(SHOULD_PRESERVE_EMPTY_ROWS: true));

        try {
            $reader->open($path);
        } catch (OpenSpoutException) {
            throw CaseImportFileException::unreadable();
        }

        try {
            return $this->readSheet($this->templateSheet($reader));
        } catch (OpenSpoutException) {
            throw CaseImportFileException::unreadable();
        } finally {
            $reader->close();
        }
    }

    /** The sheet of the template by name, else the first sheet. */
    private function templateSheet(Reader $reader): Sheet
    {
        $first = null;
        $wanted = ArabicNormalizer::forSearch(CaseImportColumns::SHEET);

        foreach ($reader->getSheetIterator() as $sheet) {
            $first ??= $sheet;
            if (ArabicNormalizer::forSearch($sheet->getName()) === $wanted) {
                return $sheet;
            }
        }

        return $first ?? throw CaseImportFileException::unreadable();
    }

    private function readSheet(Sheet $sheet): CaseImportSheet
    {
        $header = null;
        $rows = [];

        foreach ($sheet->getRowIterator() as $number => $row) {
            $number > CaseImportColumns::MAX_PHYSICAL_ROWS && throw CaseImportFileException::tooManyRows();
            $cells = array_values($row->toArray());

            if ($this->isBlank($cells)) {
                continue;
            }
            if ($header === null) {
                $header = $cells;

                continue;
            }
            $rows[$number] = $cells;
            count($rows) > CaseImportColumns::MAX_ROWS && throw CaseImportFileException::tooManyRows();
        }

        // A header with no rows is the freshly downloaded template: there is nothing to import.
        return $header === null || $rows === [] ? throw CaseImportFileException::empty() : new CaseImportSheet($header, $rows);
    }

    /** @param  list<mixed>  $cells */
    private function isBlank(array $cells): bool
    {
        foreach ($cells as $cell) {
            if ($cell !== null && (! is_string($cell) || trim($cell) !== '')) {
                return false;
            }
        }

        return true;
    }
}
