<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Remember me" is not offered: a long-lived cookie outlives the 30 minute idle limit. Fortify reads `remember`
 * on the password login and stores it for the 2FA challenge, so a crafted request is neutralised before it gets there.
 */
class IgnoreRememberMe
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->has('remember')) {
            $request->merge(['remember' => false]);
        }

        return $next($request);
    }
}
