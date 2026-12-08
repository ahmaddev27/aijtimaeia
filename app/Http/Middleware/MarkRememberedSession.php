<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A session restored from the «تذكرني» cookie never saw the password, so it is flagged until the password is
 * confirmed (see RequirePasswordAfterRemember). `viaRemember()` is true only on the request that restored the user.
 */
class MarkRememberedSession
{
    public const FLAG = 'auth.remembered_unconfirmed';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() !== null && Auth::viaRemember()) {
            $request->session()->put(self::FLAG, true);
            $request->session()->forget('auth.password_confirmed_at');
        }

        return $next($request);
    }
}
