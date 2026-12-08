<?php

namespace App\Services\ExternalCases;

use App\Support\BusinessTime;

/** The filters of the batches list. A number alone means the current business year; with a year it matches the unique key. */
final readonly class ExternalCaseBatchFilters
{
    public function __construct(
        public ?int $governorateId = null,
        public ?int $batchNumber = null,
        public ?int $batchYear = null,
    ) {}

    /** @param array<string, mixed> $input validated request input */
    public static function fromInput(array $input): self
    {
        return new self(
            governorateId: filled($input['governorate_id'] ?? null) ? (int) $input['governorate_id'] : null,
            batchNumber: filled($input['batch_number'] ?? null) ? (int) $input['batch_number'] : null,
            batchYear: filled($input['batch_year'] ?? null) ? (int) $input['batch_year'] : null,
        );
    }

    public function effectiveYear(): int
    {
        return $this->batchYear ?? BusinessTime::year();
    }

    /**
     * The filters in use by name, echoed back to the page.
     *
     * @return array<string, int>
     */
    public function used(): array
    {
        return array_filter([
            'governorate_id' => $this->governorateId,
            'batch_number' => $this->batchNumber,
            'batch_year' => $this->batchYear,
        ], fn (mixed $value): bool => $value !== null);
    }
}
