<?php

namespace App\Repositories\Eloquent;

use App\Models\Governorate;
use App\Repositories\Contracts\GovernorateIntakeRepository;

class EloquentGovernorateIntakeRepository implements GovernorateIntakeRepository
{
    public function active(): array
    {
        return Governorate::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'intake_open'])
            ->map(fn (Governorate $governorate): array => [
                'id' => (int) $governorate->id,
                'name' => $governorate->name,
                'intake_open' => (bool) $governorate->intake_open,
            ])
            ->all();
    }

    public function lockById(int $id): ?Governorate
    {
        return Governorate::query()->whereKey($id)->lockForUpdate()->first();
    }

    public function isOpen(int $id): bool
    {
        return Governorate::query()->whereKey($id)->where('intake_open', true)->exists();
    }

    public function save(Governorate $governorate): void
    {
        $governorate->save();
    }
}
