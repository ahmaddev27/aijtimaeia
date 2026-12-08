<?php

use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;

// A new export, print, letter, admin or data-copy route that forgets `remember.confirm` would let a session restored
// from the «تذكرني» cookie reach it without the password.
//
// An allowlist of every non-sensitive route would be long and would break on each new page, so the test matches
// sensitive routes by pattern instead: a name or URI that says export, print, letter, pdf, xlsx, download or batch, one
// of the export or letter limiters, or one of the admin permissions below. «report» is left out of the patterns on
// purpose: it would match the read-only report pages. `data_review.manage` is also left out: the review queue only
// lists and resolves rows; its export carries `remember.confirm` and is caught by the name pattern.
$isSensitive = function (LaravelRoute $route): bool {
    $middleware = $route->gatherMiddleware();

    if (! in_array('auth', $middleware, true)) {
        return false;
    }

    $namedSensitive = preg_match('/export|print|letter|pdf|xlsx|download|batch/i', ($route->getName() ?? '').' '.$route->uri()) === 1;
    $guarded = array_filter($middleware, fn (string $item): bool => preg_match(
        '/^throttle:(export|letter|data-copy)$|^permission:((users|roles|settings|lookups)\.manage|data\.export_full|[a-z_]+\.(export|print))$|^can:wipe-audit-log$/',
        $item,
    ) === 1);

    return $namedSensitive || $guarded !== [];
};

it('puts remember.confirm on every export, print, letter, admin and data-copy route', function () use ($isSensitive) {
    $sensitive = collect(Route::getRoutes()->getRoutes())->filter($isSensitive);

    expect($sensitive)->not->toBeEmpty();

    $missing = $sensitive
        ->reject(fn (LaravelRoute $route): bool => in_array('remember.confirm', $route->gatherMiddleware(), true))
        ->map(fn (LaravelRoute $route): string => $route->getName() ?? $route->uri())
        ->values()->all();

    expect($missing)->toBe([]);
});

it('guards the routes the issue names, so the pattern cannot drift away from them', function (string $name) {
    expect(Route::getRoutes()->getByName($name)->gatherMiddleware())->toContain('remember.confirm');
})->with([
    'exports.download', 'persons.export', 'case-studies.export', 'case-studies.letter', 'external-cases.letter', 'external-cases.export',
    'admin.data-reviews.export', 'admin.data-copy.index', 'audit.wipe',
    'admin.governorate-accounts.index', 'admin.governorate-accounts.store', 'admin.governorate-accounts.reset-password',
    'governorate.letters.store', 'governorate.letters.pdf', 'incoming-letters.index', 'incoming-letters.pdf',
    'disbursements.approve', 'disbursements.reject', 'disbursements.revert',
    'external-disbursements.approve', 'external-disbursements.reject', 'external-disbursements.revert',
]);
