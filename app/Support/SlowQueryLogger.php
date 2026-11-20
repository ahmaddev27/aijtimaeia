<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Logs slow queries and slow requests without personal data.
 *
 * Queries: SQL text only, never the bindings (they may hold names, IDs, phones).
 * Requests: route name and internal user ID only, never the URL or input.
 */
final class SlowQueryLogger
{
    public static function register(int $queryThresholdMs, int $requestThresholdMs): void
    {
        DB::listen(function (QueryExecuted $query) use ($queryThresholdMs): void {
            if ($query->time > $queryThresholdMs) {
                self::logQuery($query);
            }
        });

        app(Kernel::class)->whenRequestLifecycleIsLongerThan(
            $requestThresholdMs,
            fn (CarbonInterface $startedAt, Request $request) => self::logRequest(
                $request,
                $startedAt->diffInMilliseconds(now()),
            ),
        );
    }

    public static function logQuery(QueryExecuted $query): void
    {
        Log::warning('slow_query', [
            'sql' => $query->sql,
            'time_ms' => round($query->time, 1),
            'connection' => $query->connectionName,
        ]);
    }

    public static function logRequest(Request $request, float $durationMs): void
    {
        Log::warning('slow_request', [
            'route' => $request->route()?->getName() ?? 'unnamed',
            'user_id' => $request->user()?->getAuthIdentifier(),
            'time_ms' => round($durationMs),
        ]);
    }
}
