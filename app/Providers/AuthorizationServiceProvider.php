<?php

namespace App\Providers;

use App\Enums\RoleName;
use App\Models\User;
use App\Observers\UserObserver;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AuthorizationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // The super admin passes every gate, including viewHorizon and viewPulse.
        Gate::before(fn (?User $user) => $user?->hasRole(RoleName::SuperAdmin->value) ? true : null);

        User::observe(UserObserver::class);
    }
}
