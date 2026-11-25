<?php

namespace App\Console\Commands;

use App\Jobs\BackupDatabaseJob;
use App\Services\Backup\DatabaseBackupService;
use Illuminate\Console\Command;

class RunBackup extends Command
{
    protected $signature = 'backup:run {--sync : Run inline instead of queueing (the restore drill)}';

    protected $description = 'Queue the encrypted off-server database backup';

    public function handle(DatabaseBackupService $backup): int
    {
        if (! $this->option('sync')) {
            BackupDatabaseJob::dispatch();
            $this->info('Backup queued on the critical queue.');

            return self::SUCCESS;
        }

        $result = $backup->run();
        $this->info("Backup uploaded: {$result->objectName} ({$result->bytes} bytes, {$result->seconds} s).");

        return self::SUCCESS;
    }
}
