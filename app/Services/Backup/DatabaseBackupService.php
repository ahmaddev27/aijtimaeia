<?php

namespace App\Services\Backup;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/**
 * mysqldump | gzip | age | rclone rcat, in one pipe: nothing unencrypted is ever written to disk.
 * The script is static text; every value reaches it through environment variables, never through the command line,
 * and none of them comes from user input.
 */
class DatabaseBackupService
{
    private const SCRIPT = 'mysqldump --host="$BACKUP_DB_HOST" --port="$BACKUP_DB_PORT" --user="$BACKUP_DB_USER"'
        .' --single-transaction --quick --routines --triggers --no-tablespaces "$BACKUP_DB_NAME"'
        .' | gzip | age -r "$BACKUP_AGE_RECIPIENT" | rclone rcat "$BACKUP_TARGET"';

    public function run(): BackupResult
    {
        $this->assertConfigured();
        $started = microtime(true);
        $name = $this->objectName();
        $target = $this->remote().'/'.$name;

        $this->upload($target);
        $bytes = $this->size($target);
        $pruned = $this->prune($name);
        $seconds = round(microtime(true) - $started, 1);
        Log::info('database backup uploaded', ['object' => $name, 'bytes' => $bytes, 'seconds' => $seconds, 'pruned' => $pruned]);

        return new BackupResult($name, $bytes, $seconds, $pruned);
    }

    public function objectName(?Carbon $at = null): string
    {
        $at ??= Carbon::now('UTC');

        return config('backup.prefix').'-'.$at->copy()->utc()->format('Ymd\THis\Z').'.sql.gz.age';
    }

    public function command(): string
    {
        return "bash -o pipefail -c '".self::SCRIPT."'";
    }

    /** @return array<string, string> */
    public function environment(string $target): array
    {
        $db = config('database.connections.'.config('database.default'));

        return [
            'BACKUP_DB_HOST' => (string) $db['host'],
            'BACKUP_DB_PORT' => (string) $db['port'],
            'BACKUP_DB_USER' => (string) $db['username'],
            'BACKUP_DB_NAME' => (string) $db['database'],
            'MYSQL_PWD' => (string) $db['password'],
            'BACKUP_AGE_RECIPIENT' => (string) config('backup.age_recipient'),
            'BACKUP_TARGET' => $target,
        ];
    }

    private function upload(string $target): void
    {
        $result = Process::env($this->environment($target))->timeout((int) config('backup.timeout'))->run($this->command());

        if ($result->failed()) {
            $this->discardPartial($target);
            throw new BackupFailedException('backup pipeline failed (exit '.$result->exitCode().'): '.$this->tail($result));
        }
    }

    /** A failed dump can leave a truncated object behind; it must never count as a restorable backup. */
    private function discardPartial(string $target): void
    {
        Process::timeout(120)->run('rclone deletefile '.escapeshellarg($target));
    }

    private function size(string $target): int
    {
        $result = Process::timeout(120)->run('rclone lsf --format s '.escapeshellarg($target));
        $bytes = (int) trim($result->output());

        if ($result->failed() || $bytes <= 0) {
            throw new BackupFailedException('uploaded backup is missing or empty: '.$this->tail($result));
        }

        return $bytes;
    }

    /** Keeps the newest N objects. A failure here only warns: the new backup already exists. */
    private function prune(string $current): int
    {
        $listing = Process::timeout(120)->run('rclone lsf --files-only '.escapeshellarg($this->remote()));
        if ($listing->failed()) {
            Log::warning('backup retention listing failed');

            return 0;
        }

        $stale = $this->staleObjects($listing->output(), $current);
        $deleted = 0;
        foreach ($stale as $object) {
            if (Process::timeout(120)->run('rclone deletefile '.escapeshellarg($this->remote().'/'.$object))->successful()) {
                $deleted++;
            }
        }
        if ($deleted < count($stale)) {
            Log::warning('backup retention could not delete some old objects', ['failed' => count($stale) - $deleted]);
        }

        return $deleted;
    }

    /** @return list<string> */
    private function staleObjects(string $listing, string $current): array
    {
        $pattern = '/^'.preg_quote((string) config('backup.prefix'), '/').'-\d{8}T\d{6}Z\.sql\.gz\.age$/';
        $names = collect(preg_split('/\R/', trim($listing)))
            ->filter(fn ($name) => preg_match($pattern, (string) $name) === 1)
            ->push($current)->unique()->sort()->values();

        return $names->slice(0, max(0, $names->count() - (int) config('backup.retention')))->values()->all();
    }

    private function assertConfigured(): void
    {
        if (! is_string(config('backup.remote')) || trim(config('backup.remote')) === '') {
            throw new BackupFailedException('BACKUP_RCLONE_REMOTE is not set');
        }
        if (preg_match('/^age1[02-9ac-hj-np-z]{50,}$/', (string) config('backup.age_recipient')) !== 1) {
            throw new BackupFailedException('BACKUP_AGE_RECIPIENT is not a valid age public key');
        }
    }

    private function remote(): string
    {
        return rtrim((string) config('backup.remote'), '/');
    }

    private function tail(ProcessResult $result): string
    {
        return Str::of($result->errorOutput())->trim()->limit(500)->toString();
    }
}
