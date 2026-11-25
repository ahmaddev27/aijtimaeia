<?php

namespace App\Services\Export;

use Illuminate\Contracts\Cache\Lock;

/**
 * The user lock and the system slot held by one running export. Release is idempotent: the stream's `finally`
 * calls it, and so does the shutdown function registered when the lease is taken (a client that disconnects
 * aborts the script before `finally` runs).
 */
final class ExportLease
{
    private bool $released = false;

    public function __construct(private readonly Lock $user, private readonly Lock $slot)
    {
        register_shutdown_function($this->release(...));
    }

    public function release(): void
    {
        if ($this->released) {
            return;
        }

        $this->released = true;
        $this->slot->release();
        $this->user->release();
    }
}
