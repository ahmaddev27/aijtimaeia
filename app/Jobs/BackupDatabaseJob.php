<?php

namespace App\Jobs;

use App\Services\Backup\DatabaseBackupService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Daily encrypted off-server backup. A failure throws, so it shows as a failed job in Horizon after the retries.
 * The overlap lock drops a duplicate silently: a long run can pass the queue's retry_after and be reserved twice.
 */
class BackupDatabaseJob implements ShouldQueue
{
    use Queueable;

    private const LOCK_KEY = 'backup-database';

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public int $timeout;

    public function __construct()
    {
        $this->timeout = (int) config('backup.timeout') + 300;
        $this->onQueue('critical');
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping(self::LOCK_KEY))->dontRelease()->expireAfter($this->timeout)];
    }

    public function handle(DatabaseBackupService $backup): void
    {
        $backup->run();
    }

    public function failed(Throwable $exception): void
    {
        Log::error('database backup failed', ['exception' => $exception::class]);
    }
}
