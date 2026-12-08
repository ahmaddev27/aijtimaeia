<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The responses of the public request link stay out of browser and proxy caches. The letterhead image is the one
 * exception: it holds nothing personal, is the same for everyone and is cached for an hour (see the controller).
 */
class NoStorePublicResponses
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->routeIs('intake.public.letterhead') && $response->isSuccessful()) {
            return $response;
        }

        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }
}
