<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends a user who must change the password to the page that fixes it. Routes that perform that step (and logout) are
 * allowed through.
 */
class EnsureAccountSetupIsComplete
{
    private const PASSWORD_ROUTES = ['profile.*', 'user-password.*', 'logout'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->must_change_password && ! $request->routeIs(...self::PASSWORD_ROUTES)) {
            return $this->toPasswordChange();
        }

        return $next($request);
    }

    private function toPasswordChange(): Response
    {
        return redirect()->route('profile.edit')->with('error', trans('auth.password_change_required'));
    }
}
