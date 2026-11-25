<?php

namespace App\Providers;

use App\Listeners\AuditAuthSubscriber;
use App\Services\CaseStudies\ConfigLetterPartiesProvider;
use App\Services\CaseStudies\LetterPartiesProvider;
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
    public function register(): void
    {
        // Until the settings screen (M5-06) swaps this binding for a settings-backed provider.
        $this->app->bind(LetterPartiesProvider::class, ConfigLetterPartiesProvider::class);
    }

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

    /** 120 searches a minute and 10 exports an hour per user (NFR-SEC-04, FR-EXP-04). */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('search', fn (Request $request): Limit => Limit::perMinute(120)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response(__('persons.errors.throttled'), 429, $headers)));

        // 60 opened details pages a minute per user. A prefetch (mouse over a link) is not an opened page, so it is not counted.
        RateLimiter::for('details', fn (Request $request): Limit => $request->prefetch()
            ? Limit::none()
            : Limit::perMinute(60)
                ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
                ->response(fn (Request $request, array $headers) => response(__('persons.errors.details_throttled'), 429, $headers)));

        RateLimiter::for('export', fn (Request $request): Limit => Limit::perHour(10)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response(__('export.errors.throttled'), 429, $headers)));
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
