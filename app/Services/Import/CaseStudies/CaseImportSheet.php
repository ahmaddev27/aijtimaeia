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
}
