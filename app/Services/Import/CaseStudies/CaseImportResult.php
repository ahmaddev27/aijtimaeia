<?php

namespace App\Services\Import\CaseStudies;

/** What the result page shows after an import: counts, the outgoing-number range and the excluded row numbers only. */
final readonly class CaseImportResult
{
    public function __construct(
        public int $importId,
        public int $count,
        public string $firstNumber,
        public string $lastNumber,
        /** @var list<int> the Excel rows the user left out */
        public array $excluded = [],
    ) {}

    /** @return array{import_id: int, count: int, first_number: string, last_number: string, excluded: list<int>} */
    public function toArray(): array
    {
        return ['import_id' => $this->importId, 'count' => $this->count, 'first_number' => $this->firstNumber, 'last_number' => $this->lastNumber, 'excluded' => $this->excluded];
    }
}
