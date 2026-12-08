<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

/**
 * The limit of the audit wipe (3 an hour per user, see the `audit-wipe` limiter). Laravel's own `throttle` middleware
 * is in the middleware priority list, so it would run before `can:` and `password.confirm` and a bounce to the confirm
 * page would use up an attempt. This class is not in that list, so declared last on the route it runs last.
 */
class ThrottleAuditWipe
{
    public function __construct(private readonly ThrottleRequests $throttle) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $this->throttle->handle($request, $next, 'audit-wipe');
    }
}
