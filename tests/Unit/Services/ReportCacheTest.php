<?php

use App\Services\Reports\ReportCache;
use App\Support\DataVersion;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    config(['cache.default' => 'array']);
    Cache::flush();
});

it('builds stats:report:{name}:{version}:{hash} from the canonical filters only', function () {
    $cache = new ReportCache;
    $key = $cache->key('structure', ['b' => 2, 'a' => [3, 1], 'empty' => null, 'blank' => '']);

    expect($key)->toStartWith('stats:report:structure:'.DataVersion::current().':')
        ->and($cache->key('structure', ['a' => [1, 3], 'b' => 2]))->toBe($key)
        ->and($cache->key('structure', ['a' => [1, 3], 'b' => 3]))->not->toBe($key);
});

it('computes once per data version and again after a bump', function () {
    $cache = new ReportCache;
    $calls = 0;
    $compute = function () use (&$calls): int {
        return ++$calls;
    };

    $first = $cache->remember('totals', ['x' => 1], $compute);
    $second = $cache->remember('totals', ['x' => 1], $compute);
    DataVersion::bump();
    $third = $cache->remember('totals', ['x' => 1], $compute);

    expect([$first, $second, $third])->toBe([1, 1, 2]);
});

it('keeps results for 900 seconds', function () {
    expect(ReportCache::TTL_SECONDS)->toBe(900);
});

it('rejects a name that is not lowercase ASCII words', function () {
    (new ReportCache)->key('Bad Name', []);
})->throws(InvalidArgumentException::class);
