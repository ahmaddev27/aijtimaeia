<?php

namespace App\Providers;

use App\Listeners\AuditAuthSubscriber;
use App\Support\SlowQueryLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureMonitoring();
        Event::subscribe(AuditAuthSubscriber::class);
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
