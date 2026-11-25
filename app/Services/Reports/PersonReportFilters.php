<?php

namespace App\Services\Reports;

use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;

/**
 * Every filter of the four persons reports. Each report reads the ones that apply to it
 * (structure: governorate and sector; tasks: governorate; lists: list, committee, governorate;
 * quality: governorate, review type, review status).
 */
final readonly class PersonReportFilters
{
    public const LIST_LEADERSHIP = 'leadership';

    public const LIST_ALLOWANCE = 'allowance';

    public function __construct(
        public ?int $governorateId = null,
        public ?int $sectorId = null,
        public ?int $committeeId = null,
        public ?string $list = null,
        public ?DataReviewType $reviewType = null,
        public ?DataReviewStatus $reviewStatus = null,
    ) {}

    /**
     * The active filters only: the cache key, the export header and the echo to the page.
     *
     * @return array<string, int|string>
     */
    public function toArray(): array
    {
        return array_filter([
            'governorate_id' => $this->governorateId,
            'sector_id' => $this->sectorId,
            'committee_id' => $this->committeeId,
            'list' => $this->list,
            'type' => $this->reviewType?->value,
            'status' => $this->reviewStatus?->value,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * The same filters under the names the persons search page understands, for the links of every number.
     *
     * @return array<string, int>
     */
    public function searchQuery(): array
    {
        return array_filter([
            'governorate_id' => $this->governorateId,
        ], fn (mixed $value): bool => $value !== null);
    }
}
