<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fortify registers `password.confirm.store` with no throttle and offers no hook for one, so a stolen remember cookie
 * could guess the password there. This web-group middleware applies the `confirm-password` limiter to that one route.
 */
class ThrottleConfirmPassword
{
    public const ROUTE = 'password.confirm.store';

    public function __construct(private readonly ThrottleRequests $throttle) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->routeIs(self::ROUTE)) {
            return $next($request);
        }

        return $this->throttle->handle($request, $next, 'confirm-password');
    }
}
