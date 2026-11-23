<?php

namespace App\Services\Import;

use App\Enums\RoleSource;

/** One row for person_roles; `committeeId` and `orgTaskId` may still be temporary ids. */
final readonly class RoleDraft
{
    public function __construct(
        public PersonState $person,
        public RoleSource $source,
        public string $title,
        public string $titleNormalized,
        public ?int $orgTaskId,
        public ?int $committeeId,
    ) {}
}
