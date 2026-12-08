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

    private const SEEN = 'auth.remembered_session';

    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->session();

        // Once per session: a long-lived guard (a worker, a test) keeps `viaRemember` true on later requests.
        if ($request->user() !== null && Auth::viaRemember() && ! $session->has(self::SEEN)) {
            $session->put([self::FLAG => true, self::SEEN => true]);
            $session->forget('auth.password_confirmed_at');
        }

        return $next($request);
    }
}
