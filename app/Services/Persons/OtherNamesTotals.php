<?php

namespace App\Services\Persons;

/** What one refresh of the other names did, as totals only: no name and no id ever leaves the service. */
final readonly class OtherNamesTotals
{
    public function __construct(
        public int $scanned = 0,
        public int $withOtherNames = 0,
        public int $changed = 0,
    ) {}

    public function plus(self $other): self
    {
        return new self(
            $this->scanned + $other->scanned,
            $this->withOtherNames + $other->withOtherNames,
            $this->changed + $other->changed,
        );
    }
}
