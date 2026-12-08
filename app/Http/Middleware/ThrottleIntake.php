<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

/**
 * The limits of the public request link, applied in one place and in a fixed order: the address first, then the
 * whole link, so one address uses up its own limit and never the budget of everyone else. Laravel's own `throttle`
 * middleware is sorted behind the session start; this class is not in that list, so it stays in front of the session
 * and of every database read, and an overloaded link answers 429 before it costs anything.
 */
class ThrottleIntake
{
    public function __construct(private readonly ThrottleRequests $throttle) {}

    public function handle(Request $request, Closure $next): Response
    {
        $chain = array_reduce(
            array_reverse($this->limiters($request)),
            fn (Closure $inner, string $limiter): Closure => fn (Request $passed): Response => $this->throttle->handle($passed, $inner, $limiter),
            $next,
        );

        return $chain($request);
    }

    /** @return list<string> */
    private function limiters(Request $request): array
    {
        $writes = $request->isMethod('POST');

        return array_values(array_filter([
            'intake-ip',
            $writes ? 'intake-verify-ip' : null,
            'intake-global',
            $request->routeIs('intake.public.verify') ? 'intake-verify-global' : null,
        ]));
    }
}
