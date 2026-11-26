<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Fortify;

/** Logout also tells the browser to wipe the Inertia history kept for the signed-out user. */
class LogoutResponse implements LogoutResponseContract
{
    public function toResponse($request)
    {
        if ($request->wantsJson()) {
            return new JsonResponse('', 204);
        }

        // Written after the session was invalidated, so the flag lives in the new session.
        Inertia::clearHistory();

        return redirect(Fortify::redirects('logout', '/'));
    }
}
