<?php

namespace App\Support;

/**
 * The hosts the application answers to: the host of APP_URL and the host of the public request link. Returned as
 * anchored, case-insensitive patterns for `Request::setTrustedHosts()`; no subdomain is trusted unless it is one of them.
 */
final class TrustedHosts
{
    /**
     * @return list<string>
     */
    public static function patterns(): array
    {
        $hosts = array_filter([
            self::hostOf((string) config('app.url')),
            self::hostOf((string) config('intake.domain')),
        ]);

        return array_values(array_map(fn (string $host): string => '^'.preg_quote($host, '#').'$', array_unique($hosts)));
    }

    private static function hostOf(string $value): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $host = parse_url(str_contains($value, '://') ? $value : 'https://'.$value, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? strtolower($host) : null;
    }
}
