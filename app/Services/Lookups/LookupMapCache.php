<?php

namespace App\Services\Lookups;

use App\Models\Committee;
use App\Models\Governorate;
use App\Models\OrgTask;
use App\Models\Region;
use App\Models\Sector;
use Illuminate\Support\Facades\Cache;

/**
 * Cached id => name maps for the lookup tables (docs/DATA_MODEL.md section 8).
 * They live forever and are cleared by forgetAll() when a lookup changes or an import ends.
 * Lists of people read names from here instead of joining the lookup tables.
 */
class LookupMapCache
{
    public const KEYS = [
        'lookup:governorates',
        'lookup:sectors',
        'lookup:regions',
        'lookup:org_tasks',
        'lookup:committees',
        'lookup:committees_active',
        'lookup:tree',
    ];

    /** @return array<int, string> */
    public function governorates(): array
    {
        return Cache::rememberForever('lookup:governorates', fn (): array => Governorate::query()->pluck('name', 'id')->all());
    }

    /** @return array<int, array{0: string, 1: int}> id => [name, governorate_id] */
    public function sectors(): array
    {
        return Cache::rememberForever('lookup:sectors', fn (): array => Sector::query()
            ->get(['id', 'name', 'governorate_id'])
            ->mapWithKeys(fn (Sector $sector): array => [$sector->id => [$sector->name, $sector->governorate_id]])
            ->all());
    }

    /** @return array<int, array{0: string, 1: int}> id => [name, sector_id] */
    public function regions(): array
    {
        return Cache::rememberForever('lookup:regions', fn (): array => Region::query()
            ->get(['id', 'name', 'sector_id'])
            ->mapWithKeys(fn (Region $region): array => [$region->id => [$region->name, $region->sector_id]])
            ->all());
    }

    /** @return array<int, string> */
    public function orgTasks(): array
    {
        return Cache::rememberForever('lookup:org_tasks', fn (): array => OrgTask::query()->pluck('name', 'id')->all());
    }

    /** @return array<int, string> */
    public function committees(): array
    {
        return Cache::rememberForever('lookup:committees', fn (): array => Committee::query()->pluck('name', 'id')->all());
    }

    /** @return array<int, string> the committees a new role can be given */
    public function activeCommittees(): array
    {
        return Cache::rememberForever('lookup:committees_active', fn (): array => Committee::query()->where('is_active', true)->pluck('name', 'id')->all());
    }

    public function forgetAll(): void
    {
        foreach (self::KEYS as $key) {
            Cache::forget($key);
        }
    }
}
