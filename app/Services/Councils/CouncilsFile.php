<?php

namespace App\Services\Councils;

/** What the reader found: the sheet, its rows, whether the file has a governorate column, and notes about the file itself. */
final readonly class CouncilsFile
{
    /**
     * @param  list<CouncilRow>  $rows
     * @param  list<string>  $warnings
     */
    public function __construct(
        public string $name,
        public int $size,
        public string $sheet,
        public array $rows,
        public bool $hasGovernorate,
        public array $warnings = [],
    ) {}

    public function withWarning(string $warning): self
    {
        return new self($this->name, $this->size, $this->sheet, $this->rows, $this->hasGovernorate, [...$this->warnings, $warning]);
    }
}
