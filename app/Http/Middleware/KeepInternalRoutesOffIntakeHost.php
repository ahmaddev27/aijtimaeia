<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The application routes carry no host, so they would also answer on the host of the public request link. On that
 * host only the public routes exist: anything else is a plain 404, as if the route were not there.
 */
class KeepInternalRoutesOffIntakeHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $domain = (string) config('intake.domain');

        if ($domain !== '' && strcasecmp($request->getHost(), $domain) === 0) {
            return $this->notFound($request);
        }

        return $next($request);
    }

    /** Answered here, not thrown: the page then still carries the security and no-store headers of the public link. */
    private function notFound(Request $request): Response
    {
        $notFound = fn (): Response => app(ExceptionHandler::class)->render($request, new NotFoundHttpException);

        return app(SecurityHeaders::class)->handle($request, fn () => app(NoStorePublicResponses::class)->handle($request, $notFound));
    }
}
