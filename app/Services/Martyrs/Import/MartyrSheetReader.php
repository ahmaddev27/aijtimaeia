<?php

namespace App\Services\Martyrs\Import;

use App\Services\SheetCheck\RawSheet;
use App\Services\SheetCheck\RawSheetReader;
use App\Services\SheetCheck\SheetCheckException;
use OpenSpout\Common\Exception\IOException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;

/** Opens the list and returns its one worksheet that holds rows (empty extra sheets are common and ignored). */
final class MartyrSheetReader
{
    public function __construct(private readonly RawSheetReader $rows) {}

    /** @throws MartyrImportException */
    public function read(string $path): RawSheet
    {
        str_ends_with(mb_strtolower($path), '.xlsx') || throw MartyrImportException::notXlsx();

        $reader = new Reader(new Options(SHOULD_PRESERVE_EMPTY_ROWS: true));

        try {
            $reader->open($path);

            return $this->onlyFilledSheet($reader);
        } catch (IOException) {
            throw MartyrImportException::notXlsx();
        } catch (SheetCheckException) {
            throw MartyrImportException::tooManyRows();
        } finally {
            $reader->close();
        }
    }

    private function onlyFilledSheet(Reader $reader): RawSheet
    {
        $filled = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $raw = $this->rows->read($sheet);
            if ($raw->rows !== []) {
                $filled[] = $raw;
            }
        }

        return count($filled) === 1 ? $filled[0] : throw MartyrImportException::notOneSheet();
    }
}
