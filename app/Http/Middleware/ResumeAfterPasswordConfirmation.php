<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Watches Laravel's `password.confirm` guard from the outside.
 * A page visit (GET) that is sent to the confirm page comes back to itself. An action that cannot be replayed by a
 * redirect (a POST, a DELETE) is lost, so the page it came from is remembered and the user is told to repeat it
 * afterwards; the audit wipe also asks the audit page to reopen its dialog. A background request (a download read with fetch) is treated the same, and when it expects JSON its 423
 * answer also tells the page where to confirm.
 */
class ResumeAfterPasswordConfirmation
{
    public const INTERRUPTED = 'auth.confirm_interrupted';

    public const RESUME_WIPE = 'auth.confirm_resume_wipe';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->user() === null || ! $this->isInterruption($response)) {
            return $response;
        }

        $background = $this->isBackground($request);

        if ($background) {
            $this->rememberPage($request);
        }

        if ($background || ! $request->isMethod('GET')) {
            $request->session()->put(self::INTERRUPTED, true);
        }

        if ($request->routeIs('audit.wipe')) {
            $request->session()->put(self::RESUME_WIPE, true);
        }

        return $request->expectsJson() ? $this->withConfirmUrl($response) : $response;
    }

    /**
     * A call the page makes behind the scenes (a download read with fetch), not a visit: the browser tags it
     * `Sec-Fetch-Dest: empty`, and an Inertia visit carries its own header. Landing on the file's address after
     * the confirmation would show the raw file, so the page it was made from is the way back.
     */
    private function isBackground(Request $request): bool
    {
        return $request->expectsJson()
            || (! $request->header('X-Inertia') && $request->header('Sec-Fetch-Dest') === 'empty');
    }

    private function isInterruption(Response $response): bool
    {
        return $response->getStatusCode() === 423 || $response->isRedirect(route('password.confirm'));
    }

    /** The guards only remember the page for a redirect; a 423 has none, so the page the call was made from is kept. */
    private function rememberPage(Request $request): void
    {
        $previous = url()->previous();

        if ($previous !== '' && $previous !== route('password.confirm')) {
            $request->session()->put('url.intended', $previous);
        }
    }

    private function withConfirmUrl(Response $response): Response
    {
        if (! $response instanceof JsonResponse) {
            return $response;
        }

        return $response->setData([...(array) $response->getData(true), 'confirm_url' => route('password.confirm')]);
    }
}
