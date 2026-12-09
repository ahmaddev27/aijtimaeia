<?php

namespace App\Services\Import\CaseStudies;

/** What the reader took from the workbook: the header row and the filled rows, keyed by their Excel row number. */
final readonly class CaseImportSheet
{
    /**
     * @param  list<mixed>  $header
     * @param  array<int, list<mixed>>  $rows
     */
    public function __construct(
        public array $header,
        public array $rows,
    ) {}

    /**
     * The rows with their cells keyed by column key, in file order.
     *
     * @param  array<int, string>  $map  column index => key
     * @return array<int, array<string, mixed>> Excel row number => key => cell
     */
    public function keyed(array $map): array
    {
        $keyed = [];

        foreach ($this->rows as $number => $cells) {
            foreach ($map as $index => $key) {
                $keyed[$number][$key] = $cells[$index] ?? null;
            }
        }

        return $keyed;
    }
}
