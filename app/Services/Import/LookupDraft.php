<?php

namespace App\Services\Import;

/** A reference value the import wants to create; `tempId` is negative until the writer assigns a real id. */
final readonly class LookupDraft
{
    public function __construct(
        public string $type,
        public int $tempId,
        public ?int $parentId,
        public string $name,
        public string $normalized,
    ) {}
}
