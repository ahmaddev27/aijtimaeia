<?php

namespace App\Services\Import;

/**
 * What the readers found per sheet. Prints counts and field names only, never cell values.
 */
final class DiscoveryReport
{
    /** @var list<array{sheet: string, header_row: int, by_header: list<string>, by_content: list<string>, rows: int}> */
    private array $sheets = [];

    /** @var list<string> */
    private array $warnings = [];

    public function addSheet(SheetLayout $layout, int $rows): void
    {
        $this->sheets[] = [
            'sheet' => $layout->sheet,
            'header_row' => $layout->headerRow,
            'by_header' => array_values($layout->headerColumns),
            'by_content' => array_values($layout->contentColumns),
            'rows' => $rows,
        ];
        array_push($this->warnings, ...$layout->warnings);
    }

    public function skipEmptySheet(string $sheet): void
    {
        $this->warnings[] = "sheet_empty sheet={$sheet}";
    }

    /** @return list<array{sheet: string, header_row: int, by_header: list<string>, by_content: list<string>, rows: int}> */
    public function sheets(): array
    {
        return $this->sheets;
    }

    /** @return list<string> */
    public function warnings(): array
    {
        return $this->warnings;
    }

    public function totalRows(): int
    {
        return array_sum(array_column($this->sheets, 'rows'));
    }

    /** @return list<string> */
    public function lines(): array
    {
        return array_map(fn (array $s): string => sprintf(
            'sheet=%s header_row=%d by_header=[%s] by_content=[%s] rows=%d',
            $s['sheet'], $s['header_row'], implode(',', $s['by_header']), implode(',', $s['by_content']), $s['rows'],
        ), $this->sheets);
    }
}
