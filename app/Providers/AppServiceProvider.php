<?php

namespace App\Providers;

use App\Enums\RoleName;
use App\Http\Routing\IntakeRoutes;
use App\Listeners\AuditAuthSubscriber;
use App\Listeners\RecordLastLogin;
use App\Models\User;
use App\Support\BusinessTime;
use App\Support\ClientSource;
use App\Support\PasswordPolicy;
use App\Support\SlowQueryLogger;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void {}

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->assertBusinessTimeZone();
        $this->configureDefaults();
        $this->configureMonitoring();
        $this->configureGates();
        Event::subscribe(AuditAuthSubscriber::class);
        Event::subscribe(RecordLastLogin::class);
        $this->configureRateLimiting();
        // Registered here, before the route files are loaded (they load once all providers booted): the application's "/"
        // has no host and would otherwise answer on the public host. Nothing is registered while INTAKE_DOMAIN is empty.
        IntakeRoutes::register($this->app->make(Router::class), (string) config('intake.domain'));
    }

    /** The testing environment takes the zone from phpunit.xml; everywhere else a missing zone stops the boot. */
    protected function assertBusinessTimeZone(): void
    {
        if (! $this->app->environment('testing')) {
            BusinessTime::assertConfigured();
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): Password => PasswordPolicy::rule());
    }

    /** 120 searches and 120 detail pages a minute and 10 exports an hour per user (NFR-SEC-04, FR-EXP-04). */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('search', fn (Request $request): Limit => Limit::perMinute(120)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response(__('persons.errors.throttled'), 429, $headers)));

        // Every details request counts, a prefetch included: the client's headers are never trusted to skip the limit.
        // 120 a minute leaves room for the hover prefetch of a results page.
        RateLimiter::for('details', fn (Request $request): Limit => Limit::perMinute(120)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response(__('persons.errors.details_throttled'), 429, $headers)));

        RateLimiter::for('export', fn (Request $request): Limit => Limit::perHour(10)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response(__('export.errors.throttled'), 429, $headers)));
        RateLimiter::for('data-copy', fn (Request $request): Limit => Limit::perHour((int) config('export.data_copy.per_hour'))
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response(__('data_copy.errors.throttled'), 429, $headers)));
        // A file is read and checked in full on every call, so the preview and the import share a tight limit.
        // Fixing a file on the page means checking it again and again, as in the governorate portal.
        RateLimiter::for('case-study-import', fn (Request $request): Limit => Limit::perMinute(30)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response(__('case_study_import.errors.throttled'), 429, $headers)));
        // The sheet check reads the whole file and the registry on every call.
        RateLimiter::for('sheet-check', fn (Request $request): Limit => Limit::perMinute(20)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response()->json(['message' => __('sheet_check.errors.throttled')], 429, $headers)));
        // Checking and saving a list, and finding who a row means, read the file or the registry on every call.
        RateLimiter::for('saved-lists', fn (Request $request): Limit => Limit::perMinute(20)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response()->json(['message' => __('saved_lists.errors.throttled')], 429, $headers)));
        // The wipe is irreversible and owner-approved for the super admin only: three a user an hour at most.
        RateLimiter::for('audit-wipe', fn (Request $request): Limit => Limit::perHour(3)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response(__('audit.wipe.throttled'), 429, $headers)));
        // Reading a ticket number is audited every time; a limit keeps a stolen session from walking the whole list.
        RateLimiter::for('intake-reveal', fn (Request $request): Limit => Limit::perMinute(30)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response()->json(['message' => __('intake.errors.throttled')], 429, $headers)));
        RateLimiter::for('intake-write', fn (Request $request): Limit => Limit::perMinute(30)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response()->json(['message' => __('intake.errors.throttled')], 429, $headers)));
        RateLimiter::for('budget-write', fn (Request $request): Limit => Limit::perMinute(30)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response(__('budgets.errors.throttled'), 429, $headers)));
        $this->registerIntakeLimiters();
        RateLimiter::for('governorate-accounts', fn (Request $request): Limit => Limit::perMinute(30)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response(__('governorate_accounts.errors.throttled'), 429, $headers)));
        // The governorate portal: lists, pages and writes of one governorate account.
        RateLimiter::for('governorate-portal', fn (Request $request): Limit => Limit::perMinute(120)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response(__('governorate_accounts.errors.throttled'), 429, $headers)));
        // Adding cases by id and importing a file: the file is read and checked in full on every call.
        RateLimiter::for('governorate-cases', fn (Request $request): Limit => Limit::perMinute(30)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response(__('governorate_accounts.errors.throttled'), 429, $headers)));
        // Sending a letter to the committee and printing one: a few a minute are plenty for a person at a desk.
        RateLimiter::for('governorate-letters', fn (Request $request): Limit => Limit::perMinute(20)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response(__('governorate_accounts.errors.throttled'), 429, $headers)));
        // The committee's list and pages of the letters received.
        RateLimiter::for('incoming-letters', fn (Request $request): Limit => Limit::perMinute(60)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response(__('governorate_accounts.errors.throttled'), 429, $headers)));
        RateLimiter::for('letter', fn (Request $request): Limit => Limit::perMinute(120)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response(__('persons.errors.throttled'), 429, $headers)));
        RateLimiter::for('disbursement-search', fn (Request $request): Limit => Limit::perMinute(60)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response(__('disbursements.errors.throttled'), 429, $headers)));
        RateLimiter::for('disbursement-write', fn (Request $request): Limit => Limit::perMinute(30)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response(__('disbursements.errors.throttled'), 429, $headers)));

        // The case-study form looks a person up by national id: 60 a minute per user keeps the id list from being walked.
        RateLimiter::for('case-study-lookup', fn (Request $request): Limit => Limit::perMinute(60)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response()->json(['message' => __('case_study_create.lookup.throttled')], 429, $headers)));

        // The close names are asked for while a name is typed: wider than the lookup, still too narrow to walk the registry.
        RateLimiter::for('case-study-names', fn (Request $request): Limit => Limit::perMinute(90)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response()->json(['message' => __('case_study_create.lookup.throttled')], 429, $headers)));

        // The entry form looks a person up by national id: 60 a minute per user keeps the id list from being walked.
        RateLimiter::for('external-case-lookup', fn (Request $request): Limit => Limit::perMinute(60)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response()->json(['message' => __('external_cases.lookup.throttled')], 429, $headers)));
    }

    /**
     * Abilities no permission can grant. The role is checked explicitly, so the ability does not depend on
     * `Gate::before` letting the super admin through.
     */
    protected function configureGates(): void
    {
        Gate::define('wipe-audit-log', fn (User $user): bool => $user->hasRole(RoleName::SuperAdmin->value));
    }

    /**
     * The limits of the public request link. The keys hold the client address or a constant, never a typed number or
     * national id. The answers are plain Arabic text with status 429.
     *
     * `$request->ip()` is the real client address on purpose and no `trustProxies` is set: Caddy's `php_fastcgi` passes
     * the address of the connection as REMOTE_ADDR, and trusting forwarded headers would let a client pick its own key.
     * If a CDN or another proxy is ever placed in front, set Caddy's `trusted_proxies` first, so Caddy sees the real
     * address, and only then revisit this. The per-address limit comes before the global one in the middleware group:
     * a single address then hits its own limit and cannot use up the budget of everyone else.
     */
    private function registerIntakeLimiters(): void
    {
        $answer = fn (Request $request, array $headers) => response(__('intake_public.errors.throttled'), 429, $headers);
        $limits = fn (string $key): int => (int) config("intake.limits.{$key}");

        RateLimiter::for('intake-ip', fn (Request $request): Limit => Limit::perMinute($limits('requests_per_ip'))->by(ClientSource::key($request))->response($answer));
        RateLimiter::for('intake-global', fn (Request $request): Limit => Limit::perMinute($limits('requests_global'))->by('all')->response($answer));
        RateLimiter::for('intake-verify-ip', fn (Request $request): Limit => Limit::perMinute($limits('verify_per_ip'))->by(ClientSource::key($request))->response($answer));
        RateLimiter::for('intake-submit-ip', fn (Request $request): Limit => Limit::perMinute($limits('submit_per_ip'))->by(ClientSource::key($request))->response($answer));
        RateLimiter::for('intake-verify-global', fn (Request $request): Limit => Limit::perMinute($limits('verify_global'))->by('all')->response($answer));
        $this->registerMartyrLimiters($answer, $limits);
    }

    private function registerMartyrLimiters(Closure $answer, Closure $limits): void
    {
        $perSource = ['martyr-ip' => 'requests_per_ip', 'martyr-verify-ip' => 'martyr_verify_per_ip', 'martyr-submit-ip' => 'martyr_submit_per_ip'];
        foreach ($perSource as $name => $key) {
            RateLimiter::for($name, fn (Request $request): Limit => Limit::perMinute($limits($key))->by(ClientSource::key($request))->response($answer));
        }
        foreach (['martyr-global' => 'requests_global', 'martyr-verify-global' => 'martyr_verify_global'] as $name => $key) {
            RateLimiter::for($name, fn (Request $request): Limit => Limit::perMinute($limits($key))->by('all')->response($answer));
        }
    }

    /**
     * N+1 guard, slow-query and slow-request logging, monitoring gates.
     */
    protected function configureMonitoring(): void
    {
        Model::preventLazyLoading(! app()->isProduction());

        SlowQueryLogger::register(
            queryThresholdMs: 500,
            requestThresholdMs: 1000,
        );

        // Denied for everyone until issue #13 adds the super-admin role,
        // whose `Gate::before` grants these abilities.
        Gate::define('viewPulse', fn ($user = null): bool => false);
    }
}
