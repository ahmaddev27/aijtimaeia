<?php

namespace App\Services\Export;

use App\Exceptions\ExportLimitReached;
use Closure;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;

/**
 * One export (or PDF) at a time per user and three for the whole system (FR-EXP-04).
 *
 * Both limits are Redis locks (DATA_MODEL §8). Every lock carries a safety TTL so a crashed request frees
 * its slot, and is released in `finally`, also when the writer throws. A client that disconnects mid-stream
 * aborts the script before `finally` runs, so the same release is registered as a shutdown function too.
 */
class ExportConcurrencyGuard
{
    public const SLOTS = 3;

    public const TTL_SECONDS = 600;

    /**
     * Runs $export while holding the user's lock and one system slot.
     *
     * @template T
     *
     * @param  Closure(): T  $export
     * @return T
     *
     * @throws ExportLimitReached when the user already exports or all system slots are taken
     */
    public function run(int $userId, Closure $export): mixed
    {
        $user = $this->acquire("lock:export:user:$userId") ?? throw ExportLimitReached::userBusy();
        $slot = $this->acquireSlot();

        if ($slot === null) {
            $user->release();
            throw ExportLimitReached::systemBusy();
        }

        $released = false;
        $release = function () use ($user, $slot, &$released): void {
            if ($released) {
                return;
            }
            $released = true;
            $slot->release();
            $user->release();
        };
        register_shutdown_function($release);

        try {
            return $export();
        } finally {
            $release();
        }
    }

    private function acquireSlot(): ?Lock
    {
        for ($slot = 0; $slot < self::SLOTS; $slot++) {
            $lock = $this->acquire("lock:export:slot:$slot");

            if ($lock !== null) {
                return $lock;
            }
        }

        return null;
    }

    private function acquire(string $name): ?Lock
    {
        $lock = Cache::lock($name, self::TTL_SECONDS);

        return $lock->get() ? $lock : null;
    }
}
