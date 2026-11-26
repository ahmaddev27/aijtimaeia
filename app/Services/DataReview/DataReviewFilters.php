<?php

namespace App\Services\DataReview;

use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;

/** The list and export filters of the data review screen. */
final readonly class DataReviewFilters
{
    public const DEFAULT_PER_PAGE = 50;

    public const MAX_PER_PAGE = 100;

    public function __construct(
        public DataReviewStatus $status = DataReviewStatus::Open,
        public ?DataReviewType $type = null,
        public ?string $field = null,
        public int $perPage = self::DEFAULT_PER_PAGE,
        public ?int $person = null,
    ) {}

    /** @return array{status: string, type: ?string, field: ?string, person: ?int} */
    public function toQuery(): array
    {
        return ['status' => $this->status->value, 'type' => $this->type?->value, 'field' => $this->field, 'person' => $this->person];
    }
}
