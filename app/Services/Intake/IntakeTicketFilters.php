<?php

namespace App\Services\Intake;

use App\Enums\IntakeTicketDisplayStatus;
use App\Services\Search\SearchQuery;
use Carbon\CarbonImmutable;

/**
 * What the ticket list is narrowed by. A code searches across the other filters of the same month and governorate; a
 * batch narrows to one generation. `person` is the id or name of whoever used the ticket, `createdBy` the user who made
 * it, and the two dates (Y-m-d, business time) bound the day of use, both inclusive.
 */
final readonly class IntakeTicketFilters
{
    public const PER_PAGE = 25;

    public function __construct(
        public CarbonImmutable $period,
        public ?int $governorateId = null,
        public ?IntakeTicketDisplayStatus $status = null,
        public ?string $code = null,
        public ?int $batchId = null,
        public ?SearchQuery $person = null,
        public ?int $createdBy = null,
        public ?string $usedFrom = null,
        public ?string $usedTo = null,
    ) {}
}
