<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sensitive actions (exports, letters, user/role/settings management, data copy) ask a session that was restored
 * from the remember cookie for the password once, through Fortify's confirm-password page. A normal login passes.
 */
class RequirePasswordAfterRemember
{
    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->session();

        if (! $session->get(MarkRememberedSession::FLAG)) {
            return $next($request);
        }

        if ($session->has('auth.password_confirmed_at')) {
            $session->forget(MarkRememberedSession::FLAG);

            return $next($request);
        }

        return $request->expectsJson()
            ? response()->json(['message' => 'Password confirmation required.'], 423)
            : redirect()->guest(route('password.confirm'));
    }
}
