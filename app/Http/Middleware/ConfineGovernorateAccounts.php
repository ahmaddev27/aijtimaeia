<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A governorate account lives in its own portal (#254): every route outside the portal and the few account routes
 * below sends it back to the portal. It runs right after the session is authenticated and before the route's models
 * are bound, so an id of the main panel never answers differently (404 against redirect) for a governorate account.
 * A route that is missing from the list is bounced, which is the safe side; AccountBoundaryTest walks the whole route list.
 */
class ConfineGovernorateAccounts
{
    /** Route names a governorate account may use besides the portal itself: sign out, password and 2FA, appearance. */
    public const ALLOWED_ROUTES = [
        'governorate.*', 'home', 'logout', 'password.confirm*', 'two-factor.*',
        'profile.*', 'user-password.*', 'security.*', 'appearance.*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->isGovernorateAccount() || $request->routeIs(...self::ALLOWED_ROUTES)) {
            return $next($request);
        }

        return $request->expectsJson() ? abort(403) : redirect()->route('governorate.member-requests.index');
    }
}
