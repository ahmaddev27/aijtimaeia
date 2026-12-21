<?php

namespace App\Services\Councils;

use App\Enums\DataReviewType;

/** A review a row will open for staff: the type, the field it is about and the two values shown side by side. */
final readonly class PlannedReview
{
    public function __construct(
        public DataReviewType $type,
        public string $field,
        public ?string $existing = null,
        public ?string $incoming = null,
    ) {}
}
