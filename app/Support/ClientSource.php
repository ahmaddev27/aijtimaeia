<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The key a client is counted by in the limiters of the public request link. `$request->ip()` is the real client
 * address on purpose (no trusted proxy is set, so a client cannot pick its own key).
 */
final class ClientSource
{
    /** An IPv6 client owns a whole /64, so it is counted by that prefix: one address per request would dodge the limit. */
    public static function key(Request $request): string
    {
        $ip = (string) $request->ip();
        $packed = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? inet_pton($ip) : false;

        return $packed === false ? $ip : bin2hex(substr($packed, 0, 8)).'::/64';
    }
}
