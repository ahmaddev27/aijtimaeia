<?php

use App\Services\Backup\MysqldumpCommand;
use App\Services\DataCopy\SqlDumpStreamer;

beforeEach(function () {
    config([
        'database.default' => 'mysql',
        'database.connections.mysql.host' => 'db.internal',
        'database.connections.mysql.port' => '3307',
        'database.connections.mysql.username' => 'copy_user',
        'database.connections.mysql.password' => 's3cret-value',
        'database.connections.mysql.database' => 'registry',
    ]);
});

it('reads every connection value from the environment, the password included', function () {
    $environment = (new MysqldumpCommand)->environment();

    expect($environment)->toBe([
        'BACKUP_DB_HOST' => 'db.internal',
        'BACKUP_DB_PORT' => '3307',
        'BACKUP_DB_USER' => 'copy_user',
        'BACKUP_DB_NAME' => 'registry',
        'MYSQL_PWD' => 's3cret-value',
    ]);
});

it('never puts a connection value or the password on the command line', function () {
    $script = (new MysqldumpCommand)->script(withRoutines: true, tables: ['persons']);

    expect($script)->not->toContain('s3cret-value')->not->toContain('copy_user')->not->toContain('db.internal')
        ->not->toContain('--password')->not->toContain(' -p')
        ->toContain('--default-character-set=utf8mb4 --single-transaction --quick --complete-insert --routines --triggers --no-tablespaces "$BACKUP_DB_NAME" \'persons\'');
});

it('leaves routines and triggers out unless asked', function () {
    expect((new MysqldumpCommand)->script())->not->toContain('--routines')->toContain('--default-character-set=utf8mb4 --single-transaction --quick --complete-insert --no-tablespaces');
});

it('builds the copy as mysqldump of the eight tables into gzip, failing when either step fails', function () {
    $streamer = app(SqlDumpStreamer::class);

    expect($streamer->command())->toStartWith("bash -o pipefail -c 'mysqldump")->toEndWith(" | gzip'")
        ->and(SqlDumpStreamer::TABLES)->toBe(['governorates', 'sectors', 'regions', 'org_tasks', 'committees', 'lookup_aliases', 'persons', 'person_roles'])
        ->and($streamer->environment()['MYSQL_PWD'])->toBe('s3cret-value');

    foreach (SqlDumpStreamer::TABLES as $table) {
        expect($streamer->command())->toContain(" '$table'");
    }
});
