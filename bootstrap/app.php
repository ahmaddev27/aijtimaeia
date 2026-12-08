<?php

use App\Exceptions\ExportLimitReached;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureAccountSetupIsComplete;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\MarkRememberedSession;
use App\Http\Middleware\NoStoreForAuthenticated;
use App\Http\Middleware\RequirePasswordAfterRemember;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ThrottleConfirmPassword;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Session\Middleware\AuthenticateSession;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->alias([
            'permission' => PermissionMiddleware::class,
            'remember.confirm' => RequirePasswordAfterRemember::class,
        ]);

        // AuthenticateSession ends every other session of a user whose password hash changed (an admin reset);
        // the session that changed it stores the new hash after the response, so it keeps working.
        $middleware->web(append: [
            AuthenticateSession::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            EnsureAccountIsActive::class,
            MarkRememberedSession::class,
            ThrottleConfirmPassword::class,
            EnsureAccountSetupIsComplete::class,
            SecurityHeaders::class,
            NoStoreForAuthenticated::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A refused export is an expected answer (429 with its Arabic text, audited), not a fault to report.
        $exceptions->dontReport(ExportLimitReached::class);

        // Laravel turns TokenMismatchException into an HTTP 419 before render callbacks run.
        $exceptions->render(fn (HttpExceptionInterface $e) => $e->getStatusCode() === 419
            ? redirect()->route('login')->with('status', trans('auth.session_expired'))
            : null);
    })->create();
