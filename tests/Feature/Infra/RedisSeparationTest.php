<?php

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Redis;

class RedisProbeJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 5;

    public function handle(): void {}
}

// Uses real Redis, databases 13-15 only (never the dev databases 0-3).
const REDIS_TEST_DATABASES = ['cache' => 13, 'sessions' => 14, 'queues' => 15];

function flushRedisTestDatabases(): void
{
    foreach (array_keys(REDIS_TEST_DATABASES) as $connection) {
        Redis::connection($connection)->flushdb();
    }
}

beforeEach(function () {
    Config::set('database.redis.client', 'predis');
    Config::set('database.redis.options.prefix', 'redis_separation_test_');
    foreach (REDIS_TEST_DATABASES as $connection => $database) {
        Config::set("database.redis.{$connection}.database", $database);
    }
    Config::set('cache.default', 'redis');
    Config::set('session.driver', 'redis');

    try {
        Redis::connection('cache')->ping();
    } catch (Throwable $e) {
        // CI sets REQUIRE_REDIS so the separation can never pass unproven.
        if (filter_var(env('REQUIRE_REDIS', false), FILTER_VALIDATE_BOOL)) {
            throw $e;
        }

        $this->markTestSkipped('Redis is not reachable.');
    }

    flushRedisTestDatabases();
});

afterEach(function () {
    try {
        flushRedisTestDatabases();
    } catch (Throwable) {
        // Redis was not reachable; the test was skipped.
    }
});

it('uses three different redis databases for cache, sessions and queues', function () {
    expect(config('cache.stores.redis.connection'))->toBe('cache');
    expect(config('session.connection'))->toBe('sessions');
    expect(config('queue.connections.redis.connection'))->toBe('queues');

    $databases = array_map(
        fn (string $connection) => config("database.redis.{$connection}.database"),
        ['cache', 'sessions', 'queues'],
    );

    expect(array_unique($databases))->toHaveCount(3);
});

it('keeps sessions and queued jobs after cache:clear', function () {
    Cache::store('redis')->put('probe', 'value', 60);
    $session = app('session')->driver()->getHandler();
    $session->write('probe-session', 'payload');
    $queue = app('queue')->connection('redis');
    $queue->pushOn('default', new RedisProbeJob);

    Artisan::call('cache:clear');

    expect(Cache::store('redis')->get('probe'))->toBeNull();
    expect($session->read('probe-session'))->toBe('payload');
    expect($queue->size('default'))->toBe(1);
});
