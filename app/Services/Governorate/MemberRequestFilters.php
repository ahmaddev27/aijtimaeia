<?php

namespace App\Services\Governorate;

use App\Enums\MemberRequestStatus;

/** The filters of the portal's request list: status, a period (`Y-m-d`, both ends inclusive) and a name search. */
final readonly class MemberRequestFilters
{
    public function __construct(
        public ?MemberRequestStatus $status = null,
        public ?string $dateFrom = null,
        public ?string $dateTo = null,
        public ?string $search = null,
    ) {}

    /** @param array<string, mixed> $input validated request input */
    public static function fromInput(array $input): self
    {
        return new self(
            status: filled($input['status'] ?? null) ? MemberRequestStatus::from((string) $input['status']) : null,
            dateFrom: filled($input['date_from'] ?? null) ? (string) $input['date_from'] : null,
            dateTo: filled($input['date_to'] ?? null) ? (string) $input['date_to'] : null,
            search: filled($input['q'] ?? null) ? trim((string) $input['q']) : null,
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
            'status' => $this->status?->value,
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'q' => $this->search,
        ], fn (?string $value): bool => $value !== null);
    }
}
