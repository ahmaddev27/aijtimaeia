<?php

namespace App\Services\Reports;

use App\Support\DataVersion;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * Reads the dashboard numbers from the permanent keys `stats:dashboard` and `stats:dashboard:meta`
 * (docs/DATA_MODEL.md section 8). RefreshDashboardStatsJob replaces them after every change; a cold start
 * computes them once under a lock so concurrent first requests do not all run the aggregates.
 *
 * @phpstan-type Snapshot array{stats: array<string, mixed>, meta: array{computed_at: string, data_version: int}}
 */
class DashboardStatsService
{
    public const STATS_KEY = 'stats:dashboard';

    public const META_KEY = 'stats:dashboard:meta';

    private const LOCK_KEY = 'lock:stats:dashboard';

    public function __construct(private readonly DashboardStatsCalculator $calculator) {}

    /** @return Snapshot */
    public function snapshot(): array
    {
        return $this->cached() ?? $this->computeOnce();
    }

    /**
     * Computes and stores the numbers. The data version is read first: a write that lands during the
     * computation leaves a newer version than the meta, which marks the numbers as possibly stale.
     *
     * @return Snapshot
     */
    public function refresh(): array
    {
        $version = DataVersion::current();
        $stats = $this->calculator->compute();
        $meta = ['computed_at' => now()->utc()->toIso8601String(), 'data_version' => $version];

        Cache::forever(self::STATS_KEY, $stats);
        Cache::forever(self::META_KEY, $meta);

        return ['stats' => $stats, 'meta' => $meta];
    }

    /** @return Snapshot|null */
    private function cached(): ?array
    {
        $stats = Cache::get(self::STATS_KEY);
        $meta = Cache::get(self::META_KEY);

        return is_array($stats) && is_array($meta) ? ['stats' => $stats, 'meta' => $meta] : null;
    }

    /** @return Snapshot */
    private function computeOnce(): array
    {
        try {
            return Cache::lock(self::LOCK_KEY, 30)->block(10, fn (): array => $this->cached() ?? $this->refresh());
        } catch (LockTimeoutException) {
            return $this->cached() ?? $this->refresh();
        }
    }
}
