<?php

namespace App\Services\Backup;

/**
 * How mysqldump is run, shared by the nightly backup and the full data copy. The script is static text; every value
 * reaches it through environment variables, so the password (MYSQL_PWD) never shows in a process list or a log.
 */
class MysqldumpCommand
{
    /**
     * @param  bool  $withRoutines  adds the stored routines and triggers (the backup keeps them, the data copy has none)
     * @param  list<string>  $tables  only these tables; every one is a constant of ours, never user input
     */
    public function script(bool $withRoutines = false, array $tables = []): string
    {
        return 'mysqldump --host="$BACKUP_DB_HOST" --port="$BACKUP_DB_PORT" --user="$BACKUP_DB_USER"'
            .' --default-character-set=utf8mb4 --single-transaction --quick --complete-insert'.($withRoutines ? ' --routines --triggers' : '').' --no-tablespaces "$BACKUP_DB_NAME"'
            .implode('', array_map(fn (string $table): string => ' '.escapeshellarg($table), $tables));
    }

    /** @return array<string, string> */
    public function environment(): array
    {
        $db = config('database.connections.'.config('database.default'));

        return [
            'BACKUP_DB_HOST' => (string) $db['host'],
            'BACKUP_DB_PORT' => (string) $db['port'],
            'BACKUP_DB_USER' => (string) $db['username'],
            'BACKUP_DB_NAME' => (string) $db['database'],
            'MYSQL_PWD' => (string) $db['password'],
        ];
    }
}
