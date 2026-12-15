<?php

use Inertia\DevTools\DevTools;

it('keeps the Inertia dev tools off by default, even in the local environment', function () {
    expect(config('inertia.devtools.enabled'))->toBeFalse();

    app()->detectEnvironment(fn () => 'local');

    expect(DevTools::enabled())->toBeFalse();
});
