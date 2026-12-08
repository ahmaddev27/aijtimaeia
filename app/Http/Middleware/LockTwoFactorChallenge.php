<?php

namespace App\Http\Middleware;

use App\Support\TwoFactorThrottle;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses the 2FA answer of a user whose challenge is locked, before the code is even checked, so a correct code
 * does not open a locked challenge. Fortify has no hook for this, so it is a web-group middleware on that one route.
 */
class LockTwoFactorChallenge
{
    public const ROUTE = 'two-factor.login.store';

    public function __construct(private readonly TwoFactorThrottle $throttle) {}

    public function handle(Request $request, Closure $next): Response
    {
        $userId = $request->routeIs(self::ROUTE) ? $request->session()->get('login.id') : null;
        $seconds = $userId === null ? 0 : $this->throttle->availableIn((int) $userId);

        if ($seconds === 0) {
            return $next($request);
        }

        return redirect()->route('two-factor.login')->withErrors([
            'code' => trans('auth.two_factor_locked', ['minutes' => (int) ceil($seconds / 60)]),
        ]);
    }
}
