<?php

use Laravel\Pulse\Recorders\CacheInteractions;

/** Applies the groups the way Pulse does: the first pattern that matches rewrites the key. */
function pulseCacheGroup(string $key): string
{
    foreach ((array) config('pulse.recorders.'.CacheInteractions::class.'.groups') as $pattern => $replacement) {
        $grouped = preg_replace($pattern, $replacement, $key, count: $count);

        if ($count > 0 && $grouped !== null) {
            return $grouped;
        }
    }

    return $key;
}

it('records keys that hold an address, a user or a hash as a pattern, never the value', function (string $key, string $pattern) {
    expect(pulseCacheGroup($key))->toBe($pattern);
})->with([
    'login by account' => ['login-user:'.str_repeat('a1', 32), 'login-user:*'],
    'login by address' => ['login-ip:203.0.113.7', 'login-ip:*'],
    'login by IPv6 address' => ['login-ip:2001:db8::1', 'login-ip:*'],
    'two factor failures' => ['two-factor-fail:15', 'two-factor-fail:*'],
    'two factor lock' => ['two-factor-lock:15', 'two-factor-lock:*'],
    'request link brake by source' => ['intake-failed-source:203.0.113.0/24', 'intake-failed-source:*'],
    'request link brake by id' => ['intake-failed-id:'.str_repeat('b2', 32), 'intake-failed-id:*'],
    'person view dedupe' => ['person-view:3:77', 'person-view:*'],
    'export lock per user' => ['lock:export:user:9', 'lock:export:user:*'],
    'route throttle counter' => [md5('search9'), 'limiter:*'],
    'route throttle timer' => [md5('search9').':timer', 'limiter:*'],
    'named limiter' => ['limiter:203.0.113.7', 'limiter:*'],
    'session' => ['session:'.str_repeat('c3', 20), 'session:*'],
    'job exceptions' => ['job-exceptions:abc', 'job-exceptions:*'],
]);

it('leaves a plain cache key as it is', function () {
    expect(pulseCacheGroup('settings:all:v3'))->toBe('settings:all:v3');
});
