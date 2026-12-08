<?php

namespace App\Services\ExternalCases;

use App\Enums\ExternalCaseStatus;
use App\Support\BusinessTime;

/**
 * The filters of the external-cases list. An outgoing number alone means the current business year, never every
 * year; with a year it matches both columns, so the unique index serves the lookup.
 */
final readonly class ExternalCaseListFilters
{
    public function __construct(
        public ?ExternalCaseStatus $status = null,
        public ?int $governorateId = null,
        public ?string $dateFrom = null,
        public ?string $dateTo = null,
        public ?int $outgoingNumber = null,
        public ?int $outgoingYear = null,
        public ?string $search = null,
    ) {}

    /** @param array<string, mixed> $input validated request input */
    public static function fromInput(array $input): self
    {
        return new self(
            status: filled($input['status'] ?? null) ? ExternalCaseStatus::from($input['status']) : null,
            governorateId: filled($input['governorate_id'] ?? null) ? (int) $input['governorate_id'] : null,
            dateFrom: filled($input['date_from'] ?? null) ? (string) $input['date_from'] : null,
            dateTo: filled($input['date_to'] ?? null) ? (string) $input['date_to'] : null,
            outgoingNumber: filled($input['outgoing_number'] ?? null) ? (int) $input['outgoing_number'] : null,
            outgoingYear: filled($input['outgoing_year'] ?? null) ? (int) $input['outgoing_year'] : null,
            search: filled($input['q'] ?? null) ? trim((string) $input['q']) : null,
        );
    }

    public function effectiveYear(): int
    {
        return $this->outgoingYear ?? BusinessTime::year();
    }

    public function hasOutgoingNumber(): bool
    {
        return $this->outgoingNumber !== null;
    }

    /**
     * The filters in use by name, echoed back to the page.
     *
     * @return array<string, string|int>
     */
    public function used(): array
    {
        return array_filter([
            'status' => $this->status?->value,
            'governorate_id' => $this->governorateId,
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'outgoing_number' => $this->outgoingNumber,
            'q' => $this->search,
        ], fn (mixed $value): bool => $value !== null);
    }
}
