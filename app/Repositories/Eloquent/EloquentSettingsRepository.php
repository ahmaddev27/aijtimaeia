<?php

namespace App\Repositories\Eloquent;

use App\Models\Setting;
use App\Repositories\Contracts\SettingsRepository;

class EloquentSettingsRepository implements SettingsRepository
{
    public function allExcept(string $excludedKey): array
    {
        return Setting::query()->where('key', '!=', $excludedKey)->pluck('value', 'key')->all();
    }

    public function valuesOf(array $keys): array
    {
        return Setting::query()->whereIn('key', $keys)->pluck('value', 'key')->all();
    }

    public function lockedValuesOf(array $keys): array
    {
        return Setting::query()->whereIn('key', $keys)->lockForUpdate()->pluck('value', 'key')->all();
    }

    public function value(string $key): ?string
    {
        return Setting::query()->where('key', $key)->value('value');
    }

    public function put(string $key, ?string $value, ?int $userId): Setting
    {
        return Setting::query()->updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $userId]);
    }
}
