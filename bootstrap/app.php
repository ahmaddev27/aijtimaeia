<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureAccountSetupIsComplete;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HandlePublicInertiaRequests;
use App\Http\Middleware\KeepInternalRoutesOffIntakeHost;
use App\Http\Middleware\MarkRememberedSession;
use App\Http\Middleware\NoStoreForAuthenticated;
use App\Http\Middleware\NoStorePublicResponses;
use App\Http\Middleware\RequirePasswordAfterRemember;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ThrottleConfirmPassword;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        // The public request link goes first: it is bound to its own host, and the application's "/" (no host) would
        // otherwise answer there. Each file is wrapped in the `web` group; the intake routes opt out of it.
        web: [__DIR__.'/../routes/intake.php', __DIR__.'/../routes/web.php'],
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
        // The public request link: the usual cookie, session and CSRF layers, then its own Inertia layer (no shared
        // internal data), the security headers and no-store. It has no sign-in and no account middleware.
        $middleware->group('intake', [
            'throttle:intake-ip',
            'throttle:intake-global',
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            PreventRequestForgery::class,
            SubstituteBindings::class,
            HandlePublicInertiaRequests::class,
            SecurityHeaders::class,
            NoStorePublicResponses::class,
        ]);

        // On the host of the public link no application route answers.
        $middleware->web(prepend: [KeepInternalRoutesOffIntakeHost::class]);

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
        // Laravel turns TokenMismatchException into an HTTP 419 before render callbacks run.
        // The public link has no sign-in: an expired page returns to its own start with a plain notice.
        $exceptions->render(fn (HttpExceptionInterface $e, Request $request) => match (true) {
            $e->getStatusCode() !== 419 => null,
            $request->routeIs('intake.public.*') => redirect()->route('intake.public.start')->withErrors(['verification' => __('intake_public.errors.session_expired')]),
            default => redirect()->route('login')->with('status', trans('auth.session_expired')),
        });
    })->create();
