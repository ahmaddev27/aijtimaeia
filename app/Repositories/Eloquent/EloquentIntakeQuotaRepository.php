<?php

namespace App\Repositories\Eloquent;

use App\Models\GovernorateIntakeQuota;
use App\Repositories\Contracts\IntakeQuotaRepository;

class EloquentIntakeQuotaRepository implements IntakeQuotaRepository
{
    public function lockFor(int $governorateId, string $period): ?GovernorateIntakeQuota
    {
        return GovernorateIntakeQuota::query()
            ->where('governorate_id', $governorateId)
            ->where('period', $period)
            ->lockForUpdate()
            ->first();
    }

    public function save(int $governorateId, string $period, int $quota, int $setBy): GovernorateIntakeQuota
    {
        return GovernorateIntakeQuota::query()->updateOrCreate(
            ['governorate_id' => $governorateId, 'period' => $period],
            ['quota' => $quota, 'set_by' => $setBy],
        );
    }

    public function forPeriod(string $period): array
    {
        return GovernorateIntakeQuota::query()
            ->where('period', $period)
            ->pluck('quota', 'governorate_id')
            ->map(fn (mixed $quota): int => (int) $quota)
            ->all();
    }
}
