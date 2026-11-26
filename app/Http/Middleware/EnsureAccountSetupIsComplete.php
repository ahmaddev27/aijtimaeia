<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends a user who must change the password, or has not enabled 2FA (only when auth.two_factor_required is on), to the page that fixes it.
 * Routes that perform those steps (and logout) are allowed through.
 */
class EnsureAccountSetupIsComplete
{
    private const PASSWORD_ROUTES = ['profile.*', 'user-password.*', 'logout'];

    private const TWO_FACTOR_ROUTES = ['security.*', 'two-factor.*', 'password.confirm*', 'logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        if ($user->must_change_password) {
            return $request->routeIs(...self::PASSWORD_ROUTES) ? $next($request) : $this->toPasswordChange();
        }

        if ($this->lacksRequiredTwoFactor($user) && ! $request->routeIs(...self::TWO_FACTOR_ROUTES)) {
            return redirect()->route('security.edit');
        }

        return $next($request);
    }

    private function toPasswordChange(): Response
    {
        return redirect()->route('profile.edit')->with('error', trans('auth.password_change_required'));
    }

    private function lacksRequiredTwoFactor(object $user): bool
    {
        return config('auth.two_factor_required')
            && ! $user->two_factor_exempt && ! $user->hasEnabledTwoFactorAuthentication();
    }
}
