<?php

namespace App\Services\Councils;

/** What the reader found: the sheet, its rows and whether the file has a governorate column. */
final readonly class CouncilsFile
{
    /** @param  list<CouncilRow>  $rows */
    public function __construct(
        public string $name,
        public int $size,
        public string $sheet,
        public array $rows,
        public bool $hasGovernorate,
    ) {}
}
