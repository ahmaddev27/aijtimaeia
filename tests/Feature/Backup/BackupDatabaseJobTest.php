<?php

use App\Jobs\BackupDatabaseJob;
use App\Services\Backup\BackupFailedException;
use App\Services\Backup\DatabaseBackupService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Process\PendingProcess;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;

const FAKE_AGE_KEY = 'age1qqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqq';

beforeEach(function () {
    config([
        'backup.remote' => 'offsite:backups/aijtimaeia',
        'backup.age_recipient' => FAKE_AGE_KEY,
        'backup.retention' => 3,
    ]);
    Carbon::setTestNow('2026-11-25 00:30:00');
});

afterEach(fn () => Carbon::setTestNow());

it('declares the critical queue, tries, backoff and an overlap guard', function () {
    $job = new BackupDatabaseJob;

    expect($job->queue)->toBe('critical')
        ->and($job->tries)->toBe(3)
        ->and($job->backoff)->toBe([60, 300])
        ->and($job->timeout)->toBeGreaterThan((int) config('backup.timeout'))
        ->and($job->middleware()[0])->toBeInstanceOf(WithoutOverlapping::class);
});

it('names the object from the UTC timestamp only', function () {
    expect(app(DatabaseBackupService::class)->objectName())->toBe('aijtimaeia-20261125T003000Z.sql.gz.age');
});

it('runs one static pipeline with every value passed through the environment', function () {
    Process::fake(['*' => Process::result('1024')]);

    app(DatabaseBackupService::class)->run();

    Process::assertRan(function (PendingProcess $process) {
        $env = $process->environment;

        return str_starts_with($process->command, "bash -o pipefail -c '{ mysqldump")
            && str_contains($process->command, '--default-character-set=utf8mb4 --single-transaction --quick --routines --triggers --no-tablespaces')
            && str_contains($process->command, '--ignore-table="$BACKUP_DB_NAME".pulse_values; mysqldump')
            && str_contains($process->command, '--no-data --no-tablespaces "$BACKUP_DB_NAME" pulse_aggregates pulse_entries pulse_values; } | gzip')
            && str_contains($process->command, '| gzip | age -r "$BACKUP_AGE_RECIPIENT" | rclone rcat "$BACKUP_TARGET"')
            && ! str_contains($process->command, FAKE_AGE_KEY)
            && $env['BACKUP_AGE_RECIPIENT'] === FAKE_AGE_KEY
            && $env['BACKUP_TARGET'] === 'offsite:backups/aijtimaeia/aijtimaeia-20261125T003000Z.sql.gz.age';
    });
});

it('throws, and removes the partial object, when the pipeline exits non-zero', function () {
    Process::fake([
        '*rcat*' => Process::result(errorOutput: 'dump failed', exitCode: 2),
        '*' => Process::result(),
    ]);

    expect(fn () => app(DatabaseBackupService::class)->run())->toThrow(BackupFailedException::class, 'exit 2');

    Process::assertRan(fn (PendingProcess $p) => str_contains($p->command, 'rclone deletefile')
        && str_contains($p->command, 'aijtimaeia-20261125T003000Z.sql.gz.age'));
});

it('refuses to run without a remote or with a malformed public key', function (string $key, mixed $value) {
    config([$key => $value]);
    Process::fake();

    expect(fn () => app(DatabaseBackupService::class)->run())->toThrow(BackupFailedException::class);
    Process::assertNothingRan();
})->with([
    'no remote' => ['backup.remote', null],
    'bad key' => ['backup.age_recipient', 'not-a-key; rm -rf /'],
]);

it('keeps the newest N objects and deletes older ones only after the upload', function () {
    $listing = implode("\n", [
        'aijtimaeia-20261120T003000Z.sql.gz.age',
        'aijtimaeia-20261121T003000Z.sql.gz.age',
        'aijtimaeia-20261122T003000Z.sql.gz.age',
        'aijtimaeia-20261124T003000Z.sql.gz.age',
        'notes.txt',
    ]);
    Process::fake([
        '*lsf --files-only*' => Process::result($listing),
        '*' => Process::result('2048'),
    ]);

    $result = app(DatabaseBackupService::class)->run();

    expect($result->pruned)->toBe(2)->and($result->bytes)->toBe(2048);
    Process::assertRan(fn (PendingProcess $p) => str_contains($p->command, 'deletefile') && str_contains($p->command, '20261120T'));
    Process::assertRan(fn (PendingProcess $p) => str_contains($p->command, 'deletefile') && str_contains($p->command, '20261121T'));
    Process::assertNotRan(fn (PendingProcess $p) => str_contains($p->command, 'deletefile') && str_contains($p->command, '20261124T'));
    Process::assertNotRan(fn (PendingProcess $p) => str_contains($p->command, 'notes.txt'));
});

it('fails when the uploaded object is empty', function () {
    Process::fake(['*' => Process::result('')]);

    expect(fn () => app(DatabaseBackupService::class)->run())->toThrow(BackupFailedException::class);
});

it('queues the job on critical, and runs the service inline with --sync', function () {
    Queue::fake();
    $this->artisan('backup:run')->assertSuccessful();
    Queue::assertPushedOn('critical', BackupDatabaseJob::class);

    Process::fake(['*' => Process::result('512')]);
    $this->artisan('backup:run --sync')->assertSuccessful();
    Queue::assertPushed(BackupDatabaseJob::class, 1);
});

it('schedules the backup and the failed-job pruning daily in the business timezone', function () {
    $events = collect(app(Schedule::class)->events());
    $backup = $events->first(fn ($e) => str_contains($e->command, 'backup:run'));
    $prune = $events->first(fn ($e) => str_contains($e->command, 'queue:prune-failed --hours=720'));

    expect($backup)->not->toBeNull()
        ->and($backup->expression)->toBe('30 2 * * *')
        ->and($backup->timezone)->toBe('Europe/Bucharest')
        ->and($prune)->not->toBeNull()
        ->and($prune->timezone)->toBe('Europe/Bucharest');
});

it('runs the nightly backup only when a storage is configured', function (?string $remote, bool $runs) {
    config(['backup.remote' => $remote]);
    $backup = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'backup:run'));

    expect($backup->filtersPass(app()))->toBe($runs);
})->with([
    'configured' => ['offsite:backups/aijtimaeia', true],
    'empty' => ['', false],
    'missing' => [null, false],
]);

it('counts only the deletes that succeeded and warns without the object name', function () {
    Log::spy();
    Process::fake([
        '*lsf --files-only*' => Process::result(implode("\n", [
            'aijtimaeia-20261120T003000Z.sql.gz.age',
            'aijtimaeia-20261121T003000Z.sql.gz.age',
            'aijtimaeia-20261122T003000Z.sql.gz.age',
            'aijtimaeia-20261124T003000Z.sql.gz.age',
        ])),
        '*deletefile*20261120T*' => Process::result('', 'denied', 1),
        '*' => Process::result('2048'),
    ]);

    $result = app(DatabaseBackupService::class)->run();

    expect($result->pruned)->toBe(1);
    Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context = []) => ! str_contains(json_encode($context), '2026112'))->once();
});

it('keeps the Redis retry_after above the backup job timeout', function () {
    // The test image ships no docker/ directory or .env.example; the Backend job runs this one.
    if (! is_file(base_path('docker/compose.prod.yml')) || ! is_file(base_path('.env.example'))) {
        $this->markTestSkipped('deployment files are not in this image');
    }
    $jobTimeout = (new BackupDatabaseJob)->timeout;
    $compose = (string) file_get_contents(base_path('docker/compose.prod.yml'));
    $example = (string) file_get_contents(base_path('.env.example'));

    preg_match('/REDIS_QUEUE_RETRY_AFTER: "(\d+)"/', $compose, $fromCompose);
    preg_match('/^REDIS_QUEUE_RETRY_AFTER=(\d+)/m', $example, $fromExample);

    expect((int) ($fromCompose[1] ?? 0))->toBeGreaterThan($jobTimeout)
        ->and((int) ($fromExample[1] ?? 0))->toBeGreaterThan($jobTimeout);
});
