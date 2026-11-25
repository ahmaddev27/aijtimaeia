<?php

namespace App\Jobs;

use App\Services\Reports\DashboardStatsService;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Recomputes `stats:dashboard` after data changed. Unique until it starts, for 60 seconds, and delayed 5 seconds:
 * a burst of writes queues one job, and writes that land while it runs queue the next one.
 * The payload is empty on purpose (no ids, no names), and the job is dispatched only after the commit.
 */
class RefreshDashboardStatsJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public const DELAY_SECONDS = 5;

    public int $uniqueFor = 60;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    public bool $afterCommit = true;

    public function __construct()
    {
        $this->onQueue('low')->delay(self::DELAY_SECONDS);
    }

    public function handle(DashboardStatsService $stats): void
    {
        $stats->refresh();
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('dashboard stats refresh failed', ['exception' => $exception::class]);
    }
}
