<?php

namespace App\Services\SheetCheck;

use App\Services\Import\CaseStudies\CaseImportConverter;
use DateTimeInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Sheet;

/**
 * The rows of one worksheet as plain values: the first MAX_COLUMNS cells, a formula by its cached result, and only the
 * rows that hold something, under their Excel row number (OpenSpout must preserve empty rows).
 */
final class RawSheetReader
{
    private const MAX_PHYSICAL_ROWS = 20000;

    private const MAX_COLUMNS = 40;

    /** A formula without a result or an error cell: something is there, so the row must not look empty. */
    private const UNREADABLE_CELL = '?';

    /** @throws SheetCheckException when the worksheet is longer than the limit */
    public function read(Sheet $sheet): RawSheet
    {
        $rows = [];
        $width = 0;
        foreach ($sheet->getRowIterator() as $number => $row) {
            $number > self::MAX_PHYSICAL_ROWS && throw SheetCheckException::tooManyRows();
            $cells = $this->values($row);
            if ($cells !== []) {
                $rows[$number] = $cells;
                $width = max($width, count($cells));
            }
        }

        return new RawSheet($rows, $width);
    }

    /** Stops at the first filled row. A sheet too long to tell counts as filled, so it is not passed over in silence. */
    public function holdsRows(Sheet $sheet): bool
    {
        foreach ($sheet->getRowIterator() as $number => $row) {
            if ($number > self::MAX_PHYSICAL_ROWS || $this->values($row) !== []) {
                return true;
            }
        }

        return false;
    }

    /** @return list<mixed> the cells up to the last filled one; empty for a blank row */
    private function values(Row $row): array
    {
        $values = [];
        $length = 0;
        $count = min($row->getNumCells(), self::MAX_COLUMNS);
        for ($column = 0; $column < $count; $column++) {
            $value = isset($row->cells[$column]) ? $this->value($row->cells[$column]) : null;
            $values[] = $value;
            if (! CaseImportConverter::isEmpty($value)) {
                $length = $column + 1;
            }
        }

        return array_slice($values, 0, $length);
    }

    private function value(Cell $cell): mixed
    {
        if ($cell instanceof Cell\ErrorCell) {
            return self::UNREADABLE_CELL;
        }
        if ($cell instanceof Cell\FormulaCell) {
            return $this->plain($cell->getComputedValue() ?? self::UNREADABLE_CELL);
        }

        return $this->plain($cell->getValue());
    }

    /** Durations and rich text runs hold nothing this check reads. */
    private function plain(mixed $value): mixed
    {
        return is_scalar($value) || $value instanceof DateTimeInterface ? $value : null;
    }
}
