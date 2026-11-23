<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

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

    /** For writers that may run inside a transaction: a rollback discards the bump, so a cancelled write changes nothing. */
    public static function bumpAfterCommit(): void
    {
        DB::afterCommit(static fn (): int => self::bump());
    }
}
