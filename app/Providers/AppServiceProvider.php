<?php

namespace App\Providers;

use App\Listeners\AuditAuthSubscriber;
use App\Support\SlowQueryLogger;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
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
        $this->configureDefaults();
        $this->configureMonitoring();
        Event::subscribe(AuditAuthSubscriber::class);
        $this->configureRateLimiting();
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

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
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
        // Reading a ticket number is audited every time; a limit keeps a stolen session from walking the whole list.
        RateLimiter::for('intake-reveal', fn (Request $request): Limit => Limit::perMinute(30)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response()->json(['message' => __('intake.errors.throttled')], 429, $headers)));
        RateLimiter::for('intake-write', fn (Request $request): Limit => Limit::perMinute(30)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response()->json(['message' => __('intake.errors.throttled')], 429, $headers)));
        $this->registerIntakeLimiters();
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

        // The entry form looks a person up by national id: 60 a minute per user keeps the id list from being walked.
        RateLimiter::for('external-case-lookup', fn (Request $request): Limit => Limit::perMinute(60)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response()->json(['message' => __('external_cases.lookup.throttled')], 429, $headers)));
    }

    /**
     * The limits of the public request link. The keys hold the client address or a constant, never a typed number or
     * national id. The answers are plain Arabic text with status 429.
     */
    private function registerIntakeLimiters(): void
    {
        $answer = fn (Request $request, array $headers) => response(__('intake_public.errors.throttled'), 429, $headers);
        $limits = fn (string $key): int => (int) config("intake.limits.{$key}");

        RateLimiter::for('intake-ip', fn (Request $request): Limit => Limit::perMinute($limits('requests_per_ip'))->by((string) $request->ip())->response($answer));
        RateLimiter::for('intake-global', fn (Request $request): Limit => Limit::perMinute($limits('requests_global'))->by('all')->response($answer));
        RateLimiter::for('intake-verify-ip', fn (Request $request): Limit => Limit::perMinute($limits('verify_per_ip'))->by((string) $request->ip())->response($answer));
        RateLimiter::for('intake-verify-global', fn (Request $request): Limit => Limit::perMinute($limits('verify_global'))->by('all')->response($answer));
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
