<?php

use App\Exceptions\ExportLimitReached;
use App\Http\Middleware\ConfineGovernorateAccounts;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureAccountSetupIsComplete;
use App\Http\Middleware\EnsureGovernorateAccount;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HandlePublicInertiaRequests;
use App\Http\Middleware\KeepInternalRoutesOffIntakeHost;
use App\Http\Middleware\NoStoreForAuthenticated;
use App\Http\Middleware\NoStorePublicResponses;
use App\Http\Middleware\ResumeAfterPasswordConfirmation;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ThrottleAuditWipe;
use App\Http\Middleware\ThrottleIntake;
use App\Support\TrustedHosts;
use Illuminate\Contracts\Session\Middleware\AuthenticatesSessions;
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
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Only the host of APP_URL and the host of the public request link are served; any other Host header gets a 400
        // (Laravel skips this check in the local environment and in tests).
        $middleware->trustHosts(at: fn (): array => TrustedHosts::patterns(), subdomains: false);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->alias([
            'permission' => PermissionMiddleware::class,
            'governorate.portal' => EnsureGovernorateAccount::class,
            'throttle.audit-wipe' => ThrottleAuditWipe::class,
        ]);

        // AuthenticateSession ends every other session of a user whose password hash changed (an admin reset);
        // the session that changed it stores the new hash after the response, so it keeps working.
        // The public request link: the usual cookie, session and CSRF layers, then its own Inertia layer (no shared
        // internal data), the security headers and no-store. It has no sign-in and no account middleware.
        // The headers come first so that every answer carries them, a 429 and a 419 too; the limits come right after,
        // before the session starts and before any database work. The per-address limit precedes the global one.
        $middleware->group('intake', [
            SecurityHeaders::class,
            NoStorePublicResponses::class,
            ThrottleIntake::class,
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            PreventRequestForgery::class,
            SubstituteBindings::class,
            HandlePublicInertiaRequests::class,
        ]);

        // The portal boundary sorts right after the session check, ahead of route model binding.
        $middleware->appendToPriorityList(AuthenticatesSessions::class, ConfineGovernorateAccounts::class);

        // On the host of the public link no application route answers.
        $middleware->web(prepend: [KeepInternalRoutesOffIntakeHost::class]);

        $middleware->web(append: [
            AuthenticateSession::class,
            ConfineGovernorateAccounts::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            EnsureAccountIsActive::class,
            ResumeAfterPasswordConfirmation::class,
            EnsureAccountSetupIsComplete::class,
            SecurityHeaders::class,
            NoStoreForAuthenticated::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A refused export is an expected answer (429 with its Arabic text, audited), not a fault to report.
        $exceptions->dontReport(ExportLimitReached::class);

        // A failed validation flashes the old input into the session; person identifiers never go there (dotted
        // names cover the nested `person` payload of the case, external-case and member-request forms).
        $exceptions->dontFlash([
            'corrections', 'excluded_rows', 'national_id', 'full_name', 'name', 'phone', 'phone_primary', 'phone_secondary',
            'person.national_id', 'person.full_name', 'person.name', 'person.phone', 'person.phone_primary', 'person.phone_secondary',
            // The sheet check: which person each row of an uploaded list means.
            'choices',
            // The martyr forms: the agent, the family and the salary.
            'spouses', 'children', 'agent_name', 'agent_national_id', 'agent_phone', 'agent_phone_alt', 'address', 'salary',
            'birth_date', 'martyrdom_date', 'employer', 'job_title', 'rank_other', 'org_area', 'agent_relation', 'before_area', 'family_area',
        ]);

        // Laravel turns TokenMismatchException into an HTTP 419 before render callbacks run.
        // The public link has no sign-in: an expired page returns to its own start with a plain notice.
        $exceptions->render(fn (HttpExceptionInterface $e, Request $request) => match (true) {
            $e->getStatusCode() !== 419 => null,
            $request->routeIs('intake.public.martyrs.*') => redirect()->route('intake.public.martyrs.start')->withErrors(['verification' => __('martyrs_public.errors.session_expired')]),
            $request->routeIs('intake.public.*') => redirect()->route('intake.public.start')->withErrors(['verification' => __('intake_public.errors.session_expired')]),
            default => redirect()->route('login')->with('status', trans('auth.session_expired')),
        });
    })->create();
