<?php

use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;

// A new export, print, letter, admin or data-copy route that forgets `remember.confirm` would let a session restored
// from the «تذكرني» cookie reach it without the password.
const SENSITIVE_LIMITERS = ['throttle:export', 'throttle:letter', 'throttle:data-copy'];
const SENSITIVE_PERMISSIONS = [
    'permission:users.manage', 'permission:roles.manage', 'permission:settings.manage',
    'permission:lookups.manage', 'permission:data.export_full',
];

function isSensitive(LaravelRoute $route): bool
{
    $middleware = $route->gatherMiddleware();

    return array_intersect($middleware, [...SENSITIVE_LIMITERS, ...SENSITIVE_PERMISSIONS]) !== []
        || str_contains($route->getName() ?? '', 'export');
}

it('puts remember.confirm on every export, print, letter, admin and data-copy route', function () {
    $sensitive = collect(Route::getRoutes()->getRoutes())->filter(fn (LaravelRoute $route): bool => isSensitive($route));

    expect($sensitive)->not->toBeEmpty();

    $missing = $sensitive
        ->reject(fn (LaravelRoute $route): bool => in_array('remember.confirm', $route->gatherMiddleware(), true))
        ->map(fn (LaravelRoute $route): string => $route->getName() ?? $route->uri())
        ->values()->all();

    expect($missing)->toBe([]);
});
