<?php

namespace App\Providers;

use App\Enums\RoleName;
use App\Models\CaseStudy;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\User;
use App\Observers\UserObserver;
use App\Policies\CaseStudyPolicy;
use App\Policies\ExternalCaseBatchPolicy;
use App\Policies\ExternalCasePolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AuthorizationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // The super admin passes every gate, including viewHorizon and viewPulse. A deactivated one passes none.
        Gate::before(fn (?User $user) => $user?->is_active && $user->hasRole(RoleName::SuperAdmin->value) ? true : null);

        Gate::policy(CaseStudy::class, CaseStudyPolicy::class);
        Gate::policy(ExternalCase::class, ExternalCasePolicy::class);
        Gate::policy(ExternalCaseBatch::class, ExternalCaseBatchPolicy::class);

        User::observe(UserObserver::class);
    }
}
