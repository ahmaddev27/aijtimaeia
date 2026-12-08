<?php

namespace App\Http\Responses;

use App\Http\Middleware\ResumeAfterPasswordConfirmation;
use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\PasswordConfirmedResponse as PasswordConfirmedResponseContract;
use Laravel\Fortify\Fortify;

/**
 * Fortify's answer to a right password. When the confirmation interrupted an action that a redirect cannot replay (a
 * POST, a DELETE, a background download) the user lands back on the page they came from and is told so. The audit
 * wipe additionally asks that page to reopen its dialog; the DELETE is never sent without one more click.
 */
class PasswordConfirmedResponse implements PasswordConfirmedResponseContract
{
    public function toResponse($request)
    {
        if ($request->wantsJson()) {
            return new JsonResponse('', 201);
        }

        $session = $request->session();
        $redirect = redirect()->intended(Fortify::redirects('password-confirmation'));
        $resumeWipe = (bool) $session->pull(ResumeAfterPasswordConfirmation::RESUME_WIPE, false);
        $interrupted = (bool) $session->pull(ResumeAfterPasswordConfirmation::INTERRUPTED, false);

        if ($resumeWipe) {
            return $redirect->with(['status' => 'password-confirmed-wipe', 'resume_wipe' => true]);
        }

        return $interrupted ? $redirect->with('status', 'password-confirmed-resume') : $redirect;
    }
}
