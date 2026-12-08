<?php

namespace App\Repositories\Contracts;

use App\Models\GovernorateIntakeQuota;

interface IntakeQuotaRepository
{
    /** Reads the row with a lock, so a quota change and a generation of the same month wait for each other. */
    public function lockFor(int $governorateId, string $period): ?GovernorateIntakeQuota;

    public function save(int $governorateId, string $period, int $quota, int $setBy): GovernorateIntakeQuota;

    /** @return array<int, int> governorate id => quota */
    public function forPeriod(string $period): array;
}
