<?php

namespace App\Services\Import;

use App\Enums\RoleSource;
use Generator;
use OpenSpout\Common\Exception\IOException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Reader\XLSX\Sheet;

/**
 * Streams every sheet of a workbook as MappedRow objects (docs/DATA_MODEL.md 6.4).
 *
 * OpenSpout only reports the real Excel row number when empty rows are preserved, so they are
 * preserved and skipped here: the numbers stay true and memory stays flat.
 */
final class SheetReader
{
    public function __construct(
        private readonly HeaderDetector $detector,
        private readonly RowMapperFactory $mappers,
    ) {}

    /**
     * @return Generator<int, MappedRow>
     *
     * @throws ImportSheetException when the file cannot be opened or a sheet has no header
     */
    public function read(string $path, RoleSource $source, ?DiscoveryReport $report = null): Generator
    {
        $reader = new Reader(new Options(SHOULD_PRESERVE_EMPTY_ROWS: true));

        try {
            $reader->open($path);
        } catch (IOException) {
            throw ImportSheetException::fileNotReadable();
        }

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                yield from $this->readSheet($sheet, $source, $report ?? new DiscoveryReport);
            }
        } finally {
            $reader->close();
        }
    }

    /**
     * @return Generator<int, MappedRow>
     */
    private function readSheet(Sheet $sheet, RoleSource $source, DiscoveryReport $report): Generator
    {
        $rows = $this->nonEmptyRows($sheet);
        $head = $this->takeHead($rows);

        if ($head === [] && ! $rows->valid()) {
            $report->skipEmptySheet($sheet->getName());

            return;
        }

        $layout = $this->detector->detect($head, $sheet->getName());
        $sample = $this->takeSample($rows, $head, $layout->headerRow);
        $layout = $this->detector->completeFromContent($layout, array_values($sample), $source);
        $mapper = $this->mappers->for($source);
        $count = 0;

        foreach ($this->dataRows($sample, $rows) as $number => $cells) {
            $mapped = $mapper->map($layout, $number, $cells);
            if ($mapped !== null) {
                $count++;
                yield $mapped;
            }
        }

        $count === 0 ? $report->skipEmptySheet($layout->sheet) : $report->addSheet($layout, $count);
    }

    /**
     * @return Generator<int, list<mixed>> non-blank rows keyed by Excel row number
     */
    private function nonEmptyRows(Sheet $sheet): Generator
    {
        foreach ($sheet->getRowIterator() as $number => $row) {
            $cells = array_values($row->toArray());

            if (array_filter($cells, ColumnContentClassifier::isFilled(...)) !== []) {
                yield $number => $cells;
            }
        }
    }

    /**
     * Reads the rows of the header scan window; the next row stays in the generator.
     *
     * @param  Generator<int, list<mixed>>  $rows
     * @return array<int, list<mixed>>
     */
    private function takeHead(Generator $rows): array
    {
        $head = [];
        $limit = (int) config('import.header_scan_rows');

        while ($rows->valid() && $rows->key() <= $limit) {
            $head[$rows->key()] = $rows->current();
            $rows->next();
        }

        return $head;
    }

    /**
     * Buffers the first data rows so untitled columns can be classified before streaming on.
     *
     * @param  Generator<int, list<mixed>>  $rows
     * @param  array<int, list<mixed>>  $carry  rows already read from the scan window
     * @return array<int, list<mixed>>
     */
    private function takeSample(Generator $rows, array $carry, int $headerRow): array
    {
        $sample = array_filter($carry, fn (int $number): bool => $number > $headerRow, ARRAY_FILTER_USE_KEY);
        $max = (int) config('import.content_sample_rows');

        while ($rows->valid() && count($sample) < $max) {
            $sample[$rows->key()] = $rows->current();
            $rows->next();
        }

        return $sample;
    }

    /**
     * @param  array<int, list<mixed>>  $sample
     * @param  Generator<int, list<mixed>>  $rest
     * @return Generator<int, list<mixed>>
     */
    private function dataRows(array $sample, Generator $rest): Generator
    {
        yield from $sample;

        // A manual loop: `yield from` refuses a generator that is already finished.
        while ($rest->valid()) {
            yield $rest->key() => $rest->current();
            $rest->next();
        }
    }
}
