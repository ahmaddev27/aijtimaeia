<?php

namespace App\Services\Reports;

use App\Support\BusinessTime;
use App\Support\DataVersion;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * Reads the dashboard numbers from the permanent keys `stats:dashboard` and `stats:dashboard:meta`
 * (docs/DATA_MODEL.md section 8). RefreshDashboardStatsJob replaces them after every change; a cold start
 * computes them once under a lock so concurrent first requests do not all run the aggregates.
 *
 * The meta also holds the business month the numbers were computed for. After the 1st the "this month" figures of
 * the stored numbers belong to the previous month, so a month mismatch counts as a missing cache and the numbers are
 * recomputed on the next read, with no scheduler involved.
 *
 * @phpstan-type Snapshot array{stats: array<string, mixed>, meta: array{computed_at: string, data_version: int, month: string}}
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
        $month = BusinessTime::now()->format('Y-m');
        $version = DataVersion::current();
        $stats = $this->calculator->compute();
        $meta = ['computed_at' => now()->utc()->toIso8601String(), 'data_version' => $version, 'month' => $month];

        Cache::forever(self::STATS_KEY, $stats);
        Cache::forever(self::META_KEY, $meta);

        return ['stats' => $stats, 'meta' => $meta];
    }

    /** @return Snapshot|null */
    private function cached(): ?array
    {
        $stats = Cache::get(self::STATS_KEY);
        $meta = Cache::get(self::META_KEY);

        if (! is_array($stats) || ! is_array($meta) || ($meta['month'] ?? null) !== BusinessTime::now()->format('Y-m')) {
            return null;
        }

        return ['stats' => $stats, 'meta' => $meta];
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
