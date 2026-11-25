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
 * its slot, and is released in `finally`, also when the writer throws (a shutdown function covers a client that
 * disconnects mid-stream, see ExportLease).
 */
class ExportConcurrencyGuard
{
    public const SLOTS = 3;

    public const TTL_SECONDS = 600;

    /**
     * Takes the user's lock and one system slot. The caller releases the lease when its stream ends, so a
     * refusal can be answered before any byte of the file is sent.
     *
     * @throws ExportLimitReached when the user already exports or all system slots are taken
     */
    public function lease(int $userId): ExportLease
    {
        $user = $this->acquire("lock:export:user:$userId") ?? throw ExportLimitReached::userBusy();
        $slot = $this->acquireSlot();

        if ($slot === null) {
            $user->release();
            throw ExportLimitReached::systemBusy();
        }

        return new ExportLease($user, $slot);
    }

    /**
     * Takes a lease now and returns $export wrapped to release it in `finally`. Taking the lease before the
     * response starts lets a refusal be answered with a normal status instead of a half-sent file.
     *
     * @param  Closure(): mixed  $export
     * @return Closure(): mixed
     *
     * @throws ExportLimitReached
     */
    public function guarded(int $userId, Closure $export): Closure
    {
        $lease = $this->lease($userId);

        return function () use ($lease, $export): mixed {
            try {
                return $export();
            } finally {
                $lease->release();
            }
        };
    }

    /**
     * Runs $export while holding a lease, released in `finally` also when $export throws.
     *
     * @template T
     *
     * @param  Closure(): T  $export
     * @return T
     *
     * @throws ExportLimitReached
     */
    public function run(int $userId, Closure $export): mixed
    {
        $lease = $this->lease($userId);

        try {
            return $export();
        } finally {
            $lease->release();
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
