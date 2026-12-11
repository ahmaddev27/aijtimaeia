<?php

/**
 * Static checks of the production tuning files (M9-02). The running behaviour is verified by
 * the Docker CI job; these tests stop a settings regression from reaching it unnoticed.
 */

// The Docker test image carries no docker/ directory; the Backend CI job checks these files.
beforeEach(function () {
    if (! is_dir(base_path('docker'))) {
        $this->markTestSkipped('docker/ is not part of this image.');
    }
});

function tuningFile(string $path): string
{
    return (string) file_get_contents(base_path($path));
}

/** @return array<string, string> */
function tuningDirectives(string $path): array
{
    $values = [];
    foreach (explode("\n", tuningFile($path)) as $line) {
        if (preg_match('/^\s*([a-z_.]+)\s*=\s*(.+?)\s*$/i', $line, $m) === 1) {
            $values[$m[1]] = $m[2];
        }
    }

    return $values;
}

it('tunes OPcache for an immutable image with JIT and no preload', function () {
    $ini = tuningDirectives('docker/php/opcache.ini');

    expect($ini['opcache.validate_timestamps'])->toBe('0')
        ->and($ini['opcache.jit'])->toBe('tracing')
        ->and((int) $ini['opcache.jit_buffer_size'])->toBeGreaterThan(0)
        ->and((int) $ini['opcache.memory_consumption'])->toBeGreaterThanOrEqual(128)
        ->and($ini)->not->toHaveKey('opcache.preload');
});

it('sizes PHP-FPM workers and allows long streamed exports', function () {
    $pool = tuningDirectives('docker/php/fpm-pool.conf');

    $default = 16;

    expect($pool['pm.max_children'])->toBe('${FPM_MAX_CHILDREN}')
        ->and(tuningFile('docker/compose.prod.yml'))->toContain('FPM_MAX_CHILDREN: ${FPM_MAX_CHILDREN:-'.$default.'}')
        ->and(tuningFile('docker/Dockerfile'))->toContain('ENV FPM_MAX_CHILDREN='.$default)
        ->and((int) $pool['pm.start_servers'])->toBeLessThanOrEqual($default)
        ->and((int) $pool['pm.max_spare_servers'])->toBeLessThanOrEqual($default)
        ->and((int) $pool['request_terminate_timeout'])->toBeGreaterThanOrEqual(300)
        ->and(tuningFile('docker/php/fpm-pool.conf'))->toContain('pm.max_children = (RAM for PHP)');
});

it('configures MySQL buffer pool, slow log and utf8mb4', function () {
    $cnf = tuningDirectives('docker/mysql/my.cnf');

    expect($cnf['innodb_buffer_pool_size'])->toMatch('/^(896M|[12]G)$/')
        ->and($cnf['slow_query_log'])->toBe('ON')
        ->and((float) $cnf['long_query_time'])->toBe(0.5)
        ->and($cnf['character_set_server'])->toBe('utf8mb4')
        ->and($cnf['collation_server'])->toStartWith('utf8mb4_')
        ->and($cnf)->not->toHaveKey('sql_mode');
});

it('configures Caddy for h1/h2, compression, immutable assets and streaming', function () {
    $caddy = tuningFile('docker/Caddyfile');

    expect($caddy)->toContain('protocols h1 h2')
        ->and($caddy)->not->toContain('h3')
        ->and($caddy)->toContain('encode zstd gzip')
        ->and($caddy)->toContain('public, max-age=31536000, immutable')
        ->and($caddy)->toContain('path /build/assets/*')
        ->and($caddy)->toContain('flush_interval -1')
        ->and($caddy)->toContain('read_timeout 10m')
        ->and($caddy)->toContain('request>headers delete')
        ->and($caddy)->toContain('request>uri regexp')
        ->and($caddy)->toContain('?Strict-Transport-Security')
        ->and($caddy)->toContain('?X-Content-Type-Options')
        ->and($caddy)->toContain('resp_headers>Location delete')
        ->and($caddy)->not->toContain('Content-Security-Policy')
        ->and($caddy)->not->toMatch('/header\s+(?!@hashed|@serviceworker)[^\n]*Cache-Control/')
        ->and($caddy)->toContain('header @serviceworker Cache-Control "no-cache"');
});

it('builds an authoritative classmap and runs artisan optimize at start', function () {
    expect(tuningFile('docker/Dockerfile'))->toContain('--optimize --classmap-authoritative')
        ->and(tuningFile('docker/entrypoint.sh'))->toContain('php artisan optimize');
});
