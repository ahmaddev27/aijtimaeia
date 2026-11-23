<?php

use App\Repositories\Contracts\AuditLogRepository;
use App\Services\Audit\AuditFilters;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

// Enough rows of mixed shape for the optimizer to prefer the secondary indexes over a primary-key walk.
beforeEach(function () {
    $now = now();
    $rows = [];
    foreach (range(1, 6000) as $i) {
        $rows[] = [
            'log_name' => ['person', 'user', 'auth', 'export', 'settings'][$i % 5],
            'description' => 'x',
            'event' => ['created', 'updated', 'login', 'deleted'][$i % 4],
            'subject_type' => 'App\\Models\\Person',
            'subject_id' => $i % 900,
            'causer_type' => 'App\\Models\\User',
            'causer_id' => $i % 40,
            'created_at' => $now->subMinutes($i * 5),
            'updated_at' => $now,
        ];
    }
    foreach (array_chunk($rows, 1000) as $chunk) {
        DB::table('activity_log')->insert($chunk);
    }
    DB::statement('ANALYZE TABLE activity_log');
});

afterEach(fn () => DB::table('activity_log')->truncate());

it('serves Q14, one subject history, with the subject index', function () {
    $query = 'select * from activity_log where subject_type = ? and subject_id = ? order by id desc';
    $bindings = ['App\\Models\\Person', 17];

    $this->assertUsesIndex($query, 'idx_activity_log_subject', $bindings);
    $this->assertNoFullScan($query, $bindings);
});

it('serves Q17 by period with the created_at index', function () {
    $query = 'select * from activity_log where created_at between ? and ? order by id desc limit 50';
    $bindings = [now()->subHours(6), now()];

    $this->assertUsesIndex($query, 'idx_activity_log_created_at', $bindings);
    $this->assertNoFullScan($query, $bindings);
});

it('serves Q17 by log name and period with the (log_name, created_at) index', function () {
    $query = 'select * from activity_log where created_at between ? and ? and log_name = ? order by id desc limit 50';
    $bindings = [now()->subDays(5), now(), 'auth'];

    $this->assertUsesIndex($query, 'idx_activity_log_name_created', $bindings);
    $this->assertNoFullScan($query, $bindings);
});

it('serves Q17 by log name, event and period without a full scan', function () {
    $query = 'select * from activity_log where created_at between ? and ? and log_name = ? and event = ? order by id desc limit 50';
    $bindings = [now()->subDays(5), now(), 'auth', 'login'];

    $this->assertUsesIndex($query, 'idx_activity_log_name_created', $bindings);
    $this->assertNoFullScan($query, $bindings);
});

it('serves Q17 by user and period with the causer index', function () {
    $query = 'select * from activity_log where created_at between ? and ? and causer_id = ? order by id desc limit 50';
    $bindings = [now()->subDays(20), now(), 7];

    $this->assertUsesIndex($query, 'idx_activity_log_causer', $bindings);
    $this->assertNoFullScan($query, $bindings);
});

it('serves the object filter with period, newest first, without a full scan', function () {
    $query = 'select * from activity_log where subject_type = ? and created_at between ? and ? order by id desc limit 50';
    $bindings = ['App\Models\Person', now()->subDays(5), now()];

    $this->assertNoFullScan($query, $bindings);
});

it('plans the repository queries for the screen and the export without a full scan', function (array $input) {
    $filters = AuditFilters::fromInput($input);
    $repository = app(AuditLogRepository::class);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $repository->paginate($filters, 50);
    $repository->stream($filters, 100)->first();
    $selects = array_filter(DB::getQueryLog(), fn (array $q): bool => str_starts_with($q['query'], 'select * from `activity_log`'));
    DB::disableQueryLog();

    expect($selects)->toHaveCount(2);
    foreach ($selects as $select) {
        $this->assertNoFullScan($select['query'], $select['bindings']);
    }
})->with([
    'period only' => [[]],
    'object and period' => [['subject_type' => 'person']],
    'log name' => [['log_name' => 'auth']],
]);
