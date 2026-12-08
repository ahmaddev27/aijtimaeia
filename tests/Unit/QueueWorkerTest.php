<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\RecordQueueJob;

it('declares a backoff next to tries for the Horizon supervisor', function () {
    $supervisor = config('horizon.defaults.supervisor-1');

    expect($supervisor['tries'])->toBeGreaterThan(1)
        ->and($supervisor['backoff'])->toBeArray()->not->toBeEmpty();
});

it('processes jobs from critical, default and low in that order', function () {
    config(['queue.connections.database.after_commit' => false]);
    RecordQueueJob::$ran = [];
    DB::table('jobs')->delete();

    foreach (['low', 'default', 'critical'] as $queue) {
        dispatch((new RecordQueueJob($queue))->onConnection('database')->onQueue($queue));
    }

    Artisan::call('queue:work', [
        'connection' => 'database',
        '--queue' => 'critical,default,low',
        '--stop-when-empty' => true,
        // The worker stops after a job once the process passes --memory (128 MB by default). Late in the full suite the
        // test process itself is past that, so the limit is lifted: this test is about the queue order only.
        '--memory' => 4096,
    ]);

    expect(RecordQueueJob::$ran)->toBe(['critical', 'default', 'low']);
});
