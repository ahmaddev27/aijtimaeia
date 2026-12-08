<?php

namespace App\Http\Routing;

use App\Http\Controllers\Intake\PublicIntakeController;
use App\Http\Controllers\Intake\PublicLetterheadController;
use Illuminate\Routing\Router;

/**
 * The routes of the public request link. They are bound to the host in `intake.domain`, take no `web` middleware (the
 * `intake` group replaces it: no sign-in, no internal shared data) and are not registered at all while that host is
 * empty, so the link fails closed. The paths are listed in docker/Caddyfile too: keep both in step.
 */
final class IntakeRoutes
{
    /** @return bool whether the routes were registered */
    public static function register(Router $router, ?string $domain): bool
    {
        if ($domain === null || trim($domain) === '') {
            return false;
        }

        $router->domain(trim($domain))->middleware('intake')->withoutMiddleware('web')->name('intake.public.')
            ->group(fn () => self::routes($router));

        return true;
    }

    private static function routes(Router $router): void
    {
        $router->get('/', [PublicIntakeController::class, 'start'])->name('start');
        $router->get('letterhead', PublicLetterheadController::class)->name('letterhead');
        $router->post('verify', [PublicIntakeController::class, 'verify'])
            ->middleware(['throttle:intake-verify-ip', 'throttle:intake-verify-global'])->name('verify');
        $router->get('request', [PublicIntakeController::class, 'form'])->name('form');
        $router->post('request', [PublicIntakeController::class, 'submit'])
            ->middleware('throttle:intake-verify-ip')->name('submit');
        $router->get('done', [PublicIntakeController::class, 'done'])->name('done');
    }
}
