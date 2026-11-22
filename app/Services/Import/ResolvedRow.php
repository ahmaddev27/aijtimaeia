<?php

namespace App\Services\Import;

/** A row with its reference values resolved; unresolved raw values wait for a review. */
final readonly class ResolvedRow
{
    /** @param  list<array{0: string, 1: string}>  $unresolved lookup type and the raw text */
    public function __construct(
        public ?int $governorateId,
        public ?int $sectorId,
        public ?int $regionId,
        public ?int $taskId,
        public ?int $committeeId,
        public array $unresolved,
    ) {}
}
