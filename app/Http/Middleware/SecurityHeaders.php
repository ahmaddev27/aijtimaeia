<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/** Adds the CSP (nonce-based, self-hosted only) and the other hardening headers. */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // The nonce must exist before the view renders @vite and the inline tags.
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $response->headers->add([
            'Content-Security-Policy' => $this->policy($nonce),
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
        ]);

        if (app()->isProduction()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function policy(string $nonce): string
    {
        // Only the local Vite dev server (never in production) may add its origin.
        $dev = Vite::isRunningHot() ? ' '.$this->devOrigin() : '';

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'{$dev}",
            "style-src 'self' 'nonce-{$nonce}'{$dev}",
            "img-src 'self' data:",
            "font-src 'self'{$dev}",
            "connect-src 'self'{$dev}".($dev !== '' ? ' ws:' : ''),
            "worker-src 'self'",
            "manifest-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }

    private function devOrigin(): string
    {
        $url = trim((string) file_get_contents(public_path('hot')));
        $parts = parse_url($url);

        return ($parts['scheme'] ?? 'http').'://'.($parts['host'] ?? 'localhost').':'.($parts['port'] ?? 5173);
    }
}
