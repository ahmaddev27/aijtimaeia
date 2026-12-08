<?php

namespace App\Http\Responses;

use App\Http\Middleware\ResumeAfterPasswordConfirmation;
use App\Services\Auth\RememberedSessionState;
use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\PasswordConfirmedResponse as PasswordConfirmedResponseContract;
use Laravel\Fortify\Fortify;

/**
 * Fortify's answer to a right password: it also records the confirmation outside the session payload, and when the
 * confirmation interrupted an action that cannot be replayed (a POST, a DELETE, a background download) it says so,
 * since the user lands back on the page they came from.
 */
class PasswordConfirmedResponse implements PasswordConfirmedResponseContract
{
    public function __construct(private readonly RememberedSessionState $state) {}

    public function toResponse($request)
    {
        $session = $request->session();
        $this->state->confirm($session->getId(), (int) $session->get('auth.password_confirmed_at', time()));

        if ($request->wantsJson()) {
            return new JsonResponse('', 201);
        }

        $redirect = redirect()->intended(Fortify::redirects('password-confirmation'));

        return $session->pull(ResumeAfterPasswordConfirmation::INTERRUPTED, false)
            ? $redirect->with('status', 'password-confirmed-resume')
            : $redirect;
    }
}
