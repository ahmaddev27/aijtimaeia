<?php

namespace App\Http\Middleware;

use App\Services\Auth\RememberedSessionState;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A session restored from the «تذكرني» cookie never saw the password, so it is flagged until the password is
 * confirmed (see RequirePasswordAfterRemember). `viaRemember()` is true only on the request that restored the user.
 *
 * What was decided for the session id lives in the cache (RememberedSessionState), so a stale session write cannot
 * hand the confirmation back, nor lift the flag without a confirmation.
 */
class MarkRememberedSession
{
    public const FLAG = 'auth.remembered_unconfirmed';

    private const CONFIRMED_AT = 'auth.password_confirmed_at';

    public function __construct(private readonly RememberedSessionState $state) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() !== null) {
            $this->syncSession($request);
        }

        return $next($request);
    }

    private function syncSession(Request $request): void
    {
        $session = $request->session();
        $id = $session->getId();
        $confirmedAt = $this->state->confirmedAt($id);

        if ($confirmedAt !== null && ! $session->has(self::CONFIRMED_AT)) {
            $session->put(self::CONFIRMED_AT, $confirmedAt);
        }

        if (! Auth::viaRemember()) {
            return;
        }

        // Once per session id: a long-lived guard (a worker, a test) keeps `viaRemember` true on later requests.
        if ($this->state->begin($id)) {
            $session->put(self::FLAG, true);
            $session->forget(self::CONFIRMED_AT);
        } elseif ($confirmedAt === null) {
            // Restored again before it confirmed (the first write was lost): still unconfirmed.
            $session->put(self::FLAG, true);
        }
    }
}
