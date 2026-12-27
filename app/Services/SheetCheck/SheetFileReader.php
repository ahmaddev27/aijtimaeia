<?php

namespace App\Services\SheetCheck;

use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Reader\XLSX\Sheet;
use ZipArchive;

/** Reads the upload in streaming mode, straight from its path: nothing is copied or stored. */
final class SheetFileReader
{
    private const MAX_UNPACKED_BYTES = 60 * 1024 * 1024;

    public function __construct(
        private readonly RawSheetReader $worksheets,
        private readonly SheetColumnDetector $detector,
        private readonly SheetRowParser $parser,
    ) {}

    /** @throws SheetCheckException when the file cannot be read, the worksheet is empty, or there is too much in it */
    public function read(string $path, SheetCheckOptions $options): SheetFile
    {
        $this->assertUnpackedSize($path);
        $reader = new Reader(new Options(SHOULD_PRESERVE_EMPTY_ROWS: true));

        try {
            $reader->open($path);
        } catch (OpenSpoutException) {
            throw SheetCheckException::unreadable();
        }

        try {
            return $this->readWorkbook($reader, $options);
        } catch (OpenSpoutException) {
            throw SheetCheckException::unreadable();
        } finally {
            $reader->close();
        }
    }

    /** A small upload may unpack to far more than the server can read. */
    private function assertUnpackedSize(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw SheetCheckException::unreadable();
        }
        $bytes = 0;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $entry = $zip->statIndex($index);
            $bytes += $entry === false ? 0 : $entry['size'];
        }
        $zip->close();
        if ($bytes > self::MAX_UNPACKED_BYTES) {
            throw SheetCheckException::unreadable();
        }
    }

    private function readWorkbook(Reader $reader, SheetCheckOptions $options): SheetFile
    {
        $worksheets = [];
        $sheets = [];
        $filled = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $index = $sheet->getIndex();
            $worksheets[$index] = $sheet;
            $sheets[] = ['index' => $index, 'name' => $sheet->getName(), 'visible' => $sheet->isVisible()];
            if ($sheet->isVisible() && $this->worksheets->holdsRows($sheet)) {
                $filled[$index] = $sheet->getName();
            }
        }

        if ($options->sheet !== null) {
            $chosen = $worksheets[$options->sheet] ?? throw SheetCheckException::empty();

            return $this->readSheet($chosen, $options, $sheets, $filled);
        }

        return $this->firstUsable(array_intersect_key($worksheets, $filled), $options, $sheets, $filled);
    }

    /**
     * A cover or a summary may come before the list. When no worksheet has a name or an ID column, the first one is
     * returned as it is, for the user to say what its columns hold.
     *
     * @param  array<int, Sheet>  $worksheets
     * @param  list<array{index: int, name: string, visible: bool}>  $sheets
     * @param  array<int, string>  $filled
     */
    private function firstUsable(array $worksheets, SheetCheckOptions $options, array $sheets, array $filled): SheetFile
    {
        $first = null;
        foreach ($worksheets as $worksheet) {
            $file = $this->readSheet($worksheet, $options, $sheets, $filled);
            if ($file->columns->usable()) {
                return $file;
            }
            $first ??= $file;
        }

        return $first ?? throw SheetCheckException::empty();
    }

    /**
     * @param  list<array{index: int, name: string, visible: bool}>  $sheets
     * @param  array<int, string>  $filled  the visible worksheets that hold rows, by index
     */
    private function readSheet(Sheet $sheet, SheetCheckOptions $options, array $sheets, array $filled): SheetFile
    {
        $raw = $this->worksheets->read($sheet);
        if ($raw->rows === []) {
            throw SheetCheckException::empty();
        }
        $columns = $this->detector->detect($raw, $options->columns, $options->profile);
        $parsed = $columns->usable()
            ? $this->parser->parse($raw, $columns, $options->profile)
            : ['rows' => [], 'ignored' => [], 'ignoredCount' => 0];

        return new SheetFile(
            $sheets,
            $sheet->getIndex(),
            array_values(array_diff_key($filled, [$sheet->getIndex() => true])),
            $columns,
            $parsed['rows'],
            $parsed['ignored'],
            $parsed['ignoredCount'],
        );
    }
}
