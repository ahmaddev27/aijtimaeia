<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The page a request came from, but only when its Referer names this origin (scheme, host and port) and its path
 * matches the allowed pattern, never an address the client chose. The URL is rebuilt from the parsed parts, so
 * nothing of the raw header is ever echoed back.
 */
final class OwnOriginReferer
{
    public static function url(Request $request, string $pathPattern, string $fallback): string
    {
        $parts = parse_url((string) $request->headers->get('referer'));

        if ($parts === false || ! self::isOwnOrigin($request, $parts) || preg_match($pathPattern, $parts['path'] ?? '') !== 1) {
            return $fallback;
        }

        return $parts['path'].(isset($parts['query']) ? '?'.$parts['query'] : '').(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');
    }

    /**
     * A bare path is internal; an absolute address must match the request's scheme, host (any letter case) and port.
     *
     * @param  array<string, int|string>  $parts
     */
    private static function isOwnOrigin(Request $request, array $parts): bool
    {
        if (! isset($parts['scheme']) && ! isset($parts['host'])) {
            return true;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        return $scheme === $request->getScheme()
            && strtolower((string) ($parts['host'] ?? '')) === strtolower($request->getHost())
            && (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80)) === (int) $request->getPort();
    }
}
