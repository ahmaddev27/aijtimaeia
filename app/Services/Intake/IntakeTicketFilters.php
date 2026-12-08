<?php

namespace App\Services\Intake;

use App\Enums\IntakeTicketDisplayStatus;
use Carbon\CarbonImmutable;

/** What the ticket list is narrowed by. A code searches across the other filters of the same month and governorate; a batch narrows to one generation. */
final readonly class IntakeTicketFilters
{
    public const PER_PAGE = 25;

    public function __construct(
        public CarbonImmutable $period,
        public ?int $governorateId = null,
        public ?IntakeTicketDisplayStatus $status = null,
        public ?string $code = null,
        public ?int $batchId = null,
    ) {}
}
