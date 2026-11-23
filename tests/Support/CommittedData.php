<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use PDO;

/**
 * For suites that must commit rows (InnoDB FULLTEXT only sees committed data). Capture the connection
 * while the app is booted, then empty every table in afterAll, when facades no longer exist, so the
 * transaction-based suites that run next start from an empty database.
 */
final class CommittedData
{
    private static ?PDO $pdo = null;

    public static function track(): void
    {
        self::$pdo ??= DB::connection()->getPdo();
    }

    public static function purge(): void
    {
        if (self::$pdo === null) {
            return;
        }

        self::$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $tables = self::$pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name <> 'migrations'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $table) {
            self::$pdo->exec('TRUNCATE TABLE `'.$table.'`');
        }
        self::$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        self::$pdo = null;
    }
}
