<?php

namespace App\Services\Martyrs;

use App\Enums\MartyrLinkStatus;

/** The filters of the martyr list and its export. `q` is a name, or digits: a national id or an agent phone prefix. */
final readonly class MartyrFilters
{
    public function __construct(
        public ?string $q = null,
        public ?int $governorateId = null,
        public ?MartyrLinkStatus $linkStatus = null,
        public bool $badId = false,
    ) {}

    /** @param array<string, mixed> $input validated request input */
    public static function fromInput(array $input): self
    {
        return new self(
            q: filled($input['q'] ?? null) ? trim((string) $input['q']) : null,
            governorateId: filled($input['governorate_id'] ?? null) ? (int) $input['governorate_id'] : null,
            linkStatus: MartyrLinkStatus::tryFrom((string) ($input['link_status'] ?? '')),
            badId: (bool) ($input['bad_id'] ?? false),
        );
    }

    /**
     * The filters in use by name, echoed back to the page and the export.
     *
     * @return array<string, int|string>
     */
    public function used(): array
    {
        return array_filter([
            'q' => $this->q,
            'governorate_id' => $this->governorateId,
            'link_status' => $this->linkStatus?->value,
            'bad_id' => $this->badId ? 1 : null,
        ], fn (mixed $value): bool => $value !== null);
    }
}
