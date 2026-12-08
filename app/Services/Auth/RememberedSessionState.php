<?php

namespace App\Services\Auth;

use DateTimeInterface;
use Illuminate\Contracts\Cache\Repository;

/**
 * The «restored from the remember cookie» state of one session id, kept in the cache and not only in the session
 * payload. The payload is written back whole by every request, so a request that started before the confirmation and
 * ends after it (a prefetch, a second tab) drops the confirmation and the user is asked again. The cache entry is
 * written once and read on every request, so the payload can be repaired from it.
 */
class RememberedSessionState
{
    private const PREFIX = 'remembered-session:';

    public function __construct(private readonly Repository $cache) {}

    /** True only the first time this session id is seen restored from the cookie: the one that must confirm. */
    public function begin(string $sessionId): bool
    {
        return $this->cache->add($this->key($sessionId), ['confirmed_at' => null], $this->ttl());
    }

    public function confirm(string $sessionId, int $at): void
    {
        $this->cache->put($this->key($sessionId), ['confirmed_at' => $at], $this->ttl());
    }

    /** When the password was last confirmed in this session id, or null when it never was. */
    public function confirmedAt(string $sessionId): ?int
    {
        $state = $this->cache->get($this->key($sessionId));
        $at = is_array($state) ? ($state['confirmed_at'] ?? null) : null;

        return is_int($at) ? $at : null;
    }

    private function key(string $sessionId): string
    {
        return self::PREFIX.hash('sha256', $sessionId);
    }

    private function ttl(): DateTimeInterface
    {
        return now()->addMinutes((int) config('auth.guards.web.remember', 10080));
    }
}
