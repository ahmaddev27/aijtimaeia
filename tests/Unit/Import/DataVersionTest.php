<?php

use App\Support\DataVersion;
use Illuminate\Support\Facades\Cache;

beforeEach(fn () => config(['cache.default' => 'array']));

it('starts at 1 when the key is missing and does not reset an existing value', function () {
    Cache::forget('data_version');

    expect(DataVersion::current())->toBe(1)->and(DataVersion::bump())->toBe(2)->and(DataVersion::current())->toBe(2);
});
