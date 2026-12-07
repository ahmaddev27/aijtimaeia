<?php

namespace App\Services\Intake;

use Carbon\CarbonImmutable;

/** Which month of which governorate an export of tickets is for. */
final readonly class IntakeTicketExportFilters
{
    public function __construct(public int $governorateId, public CarbonImmutable $period) {}
}
