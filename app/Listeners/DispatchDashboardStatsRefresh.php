<?php

namespace App\Listeners;

use App\Events\DataVersionBumped;
use App\Jobs\RefreshDashboardStatsJob;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The single hook every writer reaches: writer -> DataVersion::bumpAfterCommit() -> DataVersion::bump() ->
 * DataVersionBumped -> this listener -> the unique, delayed RefreshDashboardStatsJob.
 *
 * A dispatch failure (queue or Redis down) must never fail the write that already committed, so it is logged
 * with the exception class only (messages can echo payloads).
 */
class DispatchDashboardStatsRefresh
{
    public function handle(DataVersionBumped $event): void
    {
        try {
            RefreshDashboardStatsJob::dispatch();
        } catch (Throwable $e) {
            Log::warning('dashboard stats refresh could not be queued', ['exception' => $e::class]);
        }
    }
}
