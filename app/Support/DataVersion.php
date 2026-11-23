<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * The `data_version` cache key (docs/DATA_MODEL.md section 8): search keys carry it, so bumping it after a commit
 * makes every cached search result stale at once.
 */
final class DataVersion
{
    private const KEY = 'data_version';

    public static function current(): int
    {
        Cache::add(self::KEY, 1);

        return (int) Cache::get(self::KEY, 1);
    }

    /** Call after the transaction that changed the data has committed. */
    public static function bump(): int
    {
        Cache::add(self::KEY, 1);

        return (int) Cache::increment(self::KEY);
    }
}
