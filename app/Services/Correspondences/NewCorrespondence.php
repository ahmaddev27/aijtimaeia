<?php

namespace App\Services\Correspondences;

use App\Enums\CorrespondenceKind;
use App\Enums\Currency;

/** The validated input of a new correspondence. The studies' own data is never part of it: the service re-reads it. */
final readonly class NewCorrespondence
{
    /** @param  list<int>  $studyIds */
    public function __construct(
        public CorrespondenceKind $kind,
        public array $studyIds,
        public ?string $reason = null,
        public ?int $governorateId = null,
        public ?Currency $currency = null,
    ) {}

    /** @return list<int> */
    public function uniqueIds(): array
    {
        return array_values(array_unique($this->studyIds));
    }
}
