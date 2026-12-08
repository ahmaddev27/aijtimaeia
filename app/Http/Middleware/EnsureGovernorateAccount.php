<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The portal is for governorate accounts only: staff of the main panel, the super admin included, get 403. */
class EnsureGovernorateAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->isGovernorateAccount() === true, 403);

        return $next($request);
    }
}
