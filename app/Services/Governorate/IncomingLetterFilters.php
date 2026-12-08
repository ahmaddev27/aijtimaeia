<?php

namespace App\Services\Governorate;

use App\Enums\LetterStatus;

/** The filters of the committee's list of received letters: governorate, a period (`Y-m-d`, both ends inclusive) and status. */
final readonly class IncomingLetterFilters
{
    public function __construct(
        public ?int $governorateId = null,
        public ?string $dateFrom = null,
        public ?string $dateTo = null,
        public ?LetterStatus $status = null,
    ) {}

    /** @param array<string, mixed> $input validated request input */
    public static function fromInput(array $input): self
    {
        return new self(
            governorateId: filled($input['governorate_id'] ?? null) ? (int) $input['governorate_id'] : null,
            dateFrom: filled($input['date_from'] ?? null) ? (string) $input['date_from'] : null,
            dateTo: filled($input['date_to'] ?? null) ? (string) $input['date_to'] : null,
            status: filled($input['status'] ?? null) ? LetterStatus::from((string) $input['status']) : null,
        );
    }

    /**
     * The filters in use by name, echoed back to the page.
     *
     * @return array<string, string>
     */
    public function used(): array
    {
        return array_filter([
            'governorate_id' => $this->governorateId === null ? null : (string) $this->governorateId,
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'status' => $this->status?->value,
        ], fn (?string $value): bool => $value !== null);
    }
}
