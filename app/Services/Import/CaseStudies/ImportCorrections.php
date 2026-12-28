<?php

namespace App\Services\Import\CaseStudies;

/**
 * The cells the user fixed on the import page (owner request 2026-12-22): Excel row number => column key => the new
 * text. They are laid over the sheet the reader returned before the check, so the very same parser and rules run on a
 * corrected value as on one typed in the file. The file is never edited and a correction never adds a row or a column.
 */
final readonly class ImportCorrections
{
    /** Not a column: the id of the row, sent back by a user who says it is right although its check digit is not (owner request 2026-12-28). */
    public const CONFIRMED_ID = 'id_confirmed';

    /** @param  array<int, array<string, string|null>>  $rows */
    public function __construct(public array $rows = []) {}

    public static function none(): self
    {
        return new self;
    }

    /** @param  array<int|string, mixed>  $input  the validated request data */
    public static function fromInput(array $input): self
    {
        $rows = [];

        foreach ($input as $number => $cells) {
            foreach (is_array($cells) ? $cells : [] as $key => $value) {
                $rows[(int) $number][(string) $key] = is_string($value) ? $value : null;
            }
        }

        return new self($rows);
    }

    /** The corrections without the rows the user left out: what was typed for a row that is not imported is ignored everywhere. */
    public function without(ImportExclusions $exclusions): self
    {
        return new self(array_diff_key($this->rows, array_flip($exclusions->rows)));
    }

    /**
     * Whether the user confirmed this very id for the row: a confirmation does not carry over to an id typed later.
     * Excel drops one leading zero of a real id; a number short of more digits is not an id, so it cannot be confirmed.
     */
    public function confirmsId(int $row, ?string $normalized): bool
    {
        $confirmed = $this->rows[$row][self::CONFIRMED_ID] ?? null;

        return $normalized !== null && ! str_starts_with($normalized, '00') && $confirmed !== null && CaseImportConverter::nationalId($confirmed)->normalized === $normalized;
    }

    public function isEmpty(): bool
    {
        return $this->rows === [];
    }

    public function rowCount(): int
    {
        return count($this->rows);
    }

    public function cellCount(): int
    {
        return count($this->cells());
    }

    /**
     * The corrected cells as the check echoes them, so the page keeps listing a cell after it passes.
     *
     * @return list<array{row: int, key: string, column: string|null, value: string|null}>
     */
    public function cells(): array
    {
        $rows = $this->rows;
        ksort($rows);
        $cells = [];

        foreach ($rows as $number => $values) {
            ksort($values);
            foreach (array_diff_key($values, [self::CONFIRMED_ID => true]) as $key => $value) {
                $cells[] = ['row' => $number, 'key' => $key, 'column' => CaseImportColumns::HEADERS[$key] ?? null, 'value' => $value];
            }
        }

        return $cells;
    }

    /** A fingerprint of what was corrected, in an order that does not depend on how the request listed it; empty for no corrections. */
    public function digest(): string
    {
        if ($this->isEmpty()) {
            return '';
        }

        $rows = $this->rows;
        ksort($rows);
        $lines = [];

        foreach ($rows as $number => $cells) {
            ksort($cells);
            foreach ($cells as $key => $value) {
                $lines[] = [$number, $key, $value];
            }
        }

        return hash('sha256', json_encode($lines, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /**
     * The sheet with the corrected cells in place.
     *
     * @param  list<string>|null  $keys  the columns of the import's template; the case-study template's when null
     *
     * @throws CaseImportFileException when a correction names a row the file does not have or a column its header does not have
     */
    public function apply(CaseImportSheet $sheet, ?array $keys = null): CaseImportSheet
    {
        // A header that matches nothing is reported by the check itself; there is no cell to correct then.
        $columns = array_flip(CaseImportColumns::resolve($sheet->header, $keys)['map']);
        if ($this->isEmpty() || $columns === []) {
            return $sheet;
        }

        $rows = $sheet->rows;
        foreach ($this->rows as $number => $cells) {
            isset($rows[$number]) || throw CaseImportFileException::correctionOutsideFile();
            $rows[$number] = $this->overlay($rows[$number], $cells, $columns);
        }

        return new CaseImportSheet($sheet->header, $rows);
    }

    /**
     * @param  list<mixed>  $row
     * @param  array<string, string|null>  $cells
     * @param  array<string, int>  $columns  column key => column index
     * @return list<mixed>
     */
    private function overlay(array $row, array $cells, array $columns): array
    {
        foreach (array_diff_key($cells, [self::CONFIRMED_ID => true]) as $key => $value) {
            $index = $columns[$key] ?? throw CaseImportFileException::correctionOutsideFile();
            $row = array_pad($row, $index + 1, null);
            $row[$index] = $value;
        }

        return array_values($row);
    }
}
