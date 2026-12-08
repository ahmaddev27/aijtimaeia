<?php

namespace App\Services\Import\CaseStudies;

/** What the result page shows after an import: counts and the outgoing-number range only. */
final readonly class CaseImportResult
{
    public function __construct(
        public int $importId,
        public int $count,
        public string $firstNumber,
        public string $lastNumber,
    ) {}

    /** @return array{import_id: int, count: int, first_number: string, last_number: string} */
    public function toArray(): array
    {
        return ['import_id' => $this->importId, 'count' => $this->count, 'first_number' => $this->firstNumber, 'last_number' => $this->lastNumber];
    }
}
