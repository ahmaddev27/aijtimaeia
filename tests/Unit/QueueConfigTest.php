<?php

use Laravel\Pulse\Recorders\SlowQueries;
use Laravel\Pulse\Recorders\SlowRequests;

it('declares the critical, default and low queues for Horizon in production', function () {
    expect(config('horizon.defaults.supervisor-1.queue'))->toBe(['critical', 'default', 'low']);
    expect(config('horizon.environments'))->toHaveKey('production');
});

it('runs Horizon on the queues redis connection and gives queued work a retry budget', function () {
    expect(config('horizon.use'))->toBe('queues');
    expect(config('horizon.defaults.supervisor-1.tries'))->toBeGreaterThan(1);
    expect(config('queue.connections.redis.after_commit'))->toBeTrue();
});

it('flags slow queries from 500 ms and slow requests from 1000 ms in Pulse', function () {
    expect(config('pulse.recorders.'.SlowQueries::class.'.threshold'))->toBe(500);
    expect(config('pulse.recorders.'.SlowRequests::class.'.threshold'))->toBe(1000);
});
