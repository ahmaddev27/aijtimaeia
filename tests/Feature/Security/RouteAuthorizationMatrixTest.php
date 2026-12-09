<?php

use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;

/**
 * The authorization matrix, generated from the live route list so a new route cannot ship unguarded (NFR-SEC-03).
 * Every route must be in exactly one of three classes; anything else fails here and the author must decide.
 *
 *  1. PUBLIC: reachable without signing in. An explicit allow-list below, each entry with its reason.
 *  2. SIGNED_IN: `auth` only, for pages every signed-in user owns (their own profile, the dashboard shell).
 *  3. GUARDED: `auth` plus a `permission:` or `can:` middleware. The 403 for each is asserted per route by
 *     tests/Feature/Authorization/RoutePermissionsTest.php, whose dataset is checked against this same list.
 */
const MATRIX_PUBLIC_ROUTES = [
    '#^/?$#' => 'only redirects to login or the dashboard, renders nothing',
    '#^login$#' => 'sign in',
    '#^logout$#' => 'sign out: harmless without a session',
    '#^two-factor-challenge$#' => 'second step of sign in, needs the login session',
    '#^up$#' => 'health check, returns no data',
    '#^storage/#' => 'framework file serving for the local disk, no private files are stored there',
    // Authorized by their own gate (viewHorizon / viewPulse, super admin only): tests/Feature/Monitoring/DashboardAccessTest.php.
    '#^horizon(/.*)?$#' => 'gate viewHorizon',
    '#^pulse(/.*)?$#' => 'gate viewPulse',
    // The transport of the Pulse cards. Livewire re-applies the Pulse Authorize middleware on every update.
    '#^livewire-[0-9a-f]+/#' => 'Livewire transport for Pulse; the update call needs a signed snapshot of an authorized page',
];

const MATRIX_SIGNED_IN_ROUTES = [
    '#^dashboard$#' => 'the shell; the numbers on it need reports.view (routes/dashboard.php)',
    '#^governorate$#' => 'the governorate home: numbers of the own governorate only, 403 for staff by governorate.portal (#281)',
    // Exact URIs only: a new route under settings/ or user/ is not listed here, so it must carry a permission or be added on purpose.
    '#^settings$#' => 'redirect to the own profile page',
    '#^settings/profile$#' => 'the own profile page',
    '#^settings/password$#' => 'the own password change',
    '#^settings/security$#' => 'the own two-factor settings page',
    '#^settings/security/qr-code$#' => 'the own two-factor QR code, behind password confirmation',
    '#^settings/appearance$#' => 'the own appearance preference',
    '#^user/confirm-password$#' => 'Fortify password confirmation, own session only',
    '#^user/confirmed-password-status$#' => 'Fortify: whether the own session confirmed the password',
    '#^user/two-factor-authentication$#' => 'Fortify: enable or disable two-factor for the own account',
    '#^user/confirmed-two-factor-authentication$#' => 'Fortify: confirm two-factor for the own account',
    '#^user/two-factor-qr-code$#' => 'Fortify: the own two-factor QR code',
    '#^user/two-factor-secret-key$#' => 'Fortify: the own two-factor secret key',
    '#^user/two-factor-recovery-codes$#' => 'Fortify: the own recovery codes',
    '#^exports/\{type\}$#' => 'the permission comes from each export definition and is checked in the request: ExportDownloadTest answers 403 per type',
];

/** @return list<string> */
function matrixMiddlewareOf(LaravelRoute $route): array
{
    return array_values(array_filter($route->gatherMiddleware(), 'is_string'));
}

/** @param array<string, string> $patterns */
function matrixMatchesAny(string $uri, array $patterns): bool
{
    foreach (array_keys($patterns) as $pattern) {
        if (preg_match($pattern, $uri)) {
            return true;
        }
    }

    return false;
}

function matrixHasMiddleware(LaravelRoute $route, string $pattern): bool
{
    foreach (matrixMiddlewareOf($route) as $middleware) {
        if (preg_match($pattern, $middleware)) {
            return true;
        }
    }

    return false;
}

/**
 * The internal application. The public request link is left out by its route names: it has its own host, no sign-in,
 * and its own tests (tests/Feature/Intake/PublicIntake*Test.php, which also prove it is not on the internal host).
 *
 * @return list<LaravelRoute>
 */
function matrixApplicationRoutes(): array
{
    return array_values(array_filter(
        Route::getRoutes()->getRoutes(),
        fn (LaravelRoute $route) => ! str_starts_with($route->uri(), '_') && $route->uri() !== 'sanctum/csrf-cookie'
            && ! str_starts_with((string) $route->getName(), 'intake.public.'),
    ));
}

it('has an auth middleware on every route outside the public allow-list', function () {
    $open = [];
    foreach (matrixApplicationRoutes() as $route) {
        if (! matrixMatchesAny($route->uri(), MATRIX_PUBLIC_ROUTES) && ! matrixHasMiddleware($route, '/^auth(:.*)?$/')) {
            $open[] = implode('|', $route->methods()).' '.$route->uri();
        }
    }

    expect($open)->toBe([]);
});

it('has a permission or can middleware on every signed-in route that is not an own-account page', function () {
    $unguarded = [];
    foreach (matrixApplicationRoutes() as $route) {
        $guarded = matrixHasMiddleware($route, '/^(permission|can):/');
        if (! matrixMatchesAny($route->uri(), MATRIX_PUBLIC_ROUTES) && ! $guarded && ! matrixMatchesAny($route->uri(), MATRIX_SIGNED_IN_ROUTES)) {
            $unguarded[] = implode('|', $route->methods()).' '.$route->uri();
        }
    }

    expect($unguarded)->toBe([]);
});

it('answers every write route to a guest with a redirect to login, a 401 or a 404 (route constraint), never with data', function () {
    foreach (matrixApplicationRoutes() as $route) {
        $isWrite = array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) !== [];
        if (! $isWrite || matrixMatchesAny($route->uri(), MATRIX_PUBLIC_ROUTES)) {
            continue;
        }
        $uri = preg_replace('/\{[^}]+\}/', '1', $route->uri());
        $status = test()->call($route->methods()[0], '/'.$uri)->getStatusCode();

        expect($status)->toBeIn([302, 401, 404, 419], $route->uri());
    }
});
