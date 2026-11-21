<?php

namespace App\Services\Import;

use App\Enums\RoleSource;

/**
 * One data row of a workbook, ready for the merge engine.
 *
 * `cells` keeps the original values under their header (or `col_<n>` when untitled) for source_records.raw_data.
 * `fields` holds the logical values; national id and phone cells stay raw for NationalId and PhoneNormalizer.
 */
final readonly class MappedRow
{
    /**
     * @param  array<string, mixed>  $cells
     * @param  array<string, mixed>  $fields
     * @param  list<string>  $warnings  codes only, never values
     */
    public function __construct(
        public RoleSource $source,
        public string $sheet,
        public int $rowNumber,
        public array $cells,
        public array $fields,
        public string $rowHash,
        public array $warnings = [],
    ) {}
}
