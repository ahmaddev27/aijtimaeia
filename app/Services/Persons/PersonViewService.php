<?php

namespace App\Services\Persons;

use App\Jobs\RecordPersonView;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The one way a person view reaches the audit log (FR-AUD-01). A user who opens the same person again within
 * the window is not logged twice, so a hover prefetch followed by a click writes one row. The cache key holds
 * the two internal ids only; the queue payload holds the two ids and the time.
 */
class PersonViewService
{
    public const DEDUPE_SECONDS = 300;

    public function record(int $personId, ?int $userId): void
    {
        // Cache::add is atomic: only the first caller in the window gets true.
        if (! Cache::add($this->key($personId, $userId), 1, self::DEDUPE_SECONDS)) {
            return;
        }

        try {
            RecordPersonView::dispatch($personId, $userId, CarbonImmutable::now());
        } catch (Throwable $e) {
            // The view was not queued, so the next open must be able to audit it instead of waiting out the window.
            Cache::forget($this->key($personId, $userId));

            throw $e;
        }
    }

    private function key(int $personId, ?int $userId): string
    {
        return 'person-view:'.($userId ?? 0).':'.$personId;
    }
}
