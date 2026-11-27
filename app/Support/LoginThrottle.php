<?php

namespace App\Support;

use Illuminate\Http\Request;
use Laravel\Fortify\LoginRateLimiter;

/**
 * Fortify's limiter hardcodes a 60 second window; the SRS asks for 5 failures then a 15 minute lock.
 * A second counter per IP stops one address from guessing across many usernames: 20 failures from it in
 * 15 minutes refuse every login from it for the rest of that window. Only failures count, so a shared
 * office address is not blocked by people who sign in correctly.
 */
class LoginThrottle extends LoginRateLimiter
{
    public const MAX_ATTEMPTS = 5;

    public const LOCK_SECONDS = 900;

    public const MAX_IP_FAILURES = 20;

    public function tooManyAttempts($request)
    {
        return $this->limiter->tooManyAttempts($this->lockKey($request), 1)
            || $this->limiter->tooManyAttempts($this->ipKey($request), self::MAX_IP_FAILURES);
    }

    public function increment($request)
    {
        $key = $this->throttleKey($request);

        $this->limiter->hit($key, self::LOCK_SECONDS);
        $this->limiter->hit($this->ipKey($request), self::LOCK_SECONDS);

        // The counter's expiry is fixed by the first failure, so the lock gets its own key that
        // starts at the failure that reached the limit and lasts the full window from that moment.
        if ($this->limiter->attempts($key) >= self::MAX_ATTEMPTS) {
            $this->limiter->hit($this->lockKey($request), self::LOCK_SECONDS);
        }
    }

    public function availableIn($request)
    {
        return max(
            $this->limiter->availableIn($this->lockKey($request)),
            $this->limiter->tooManyAttempts($this->ipKey($request), self::MAX_IP_FAILURES)
                ? $this->limiter->availableIn($this->ipKey($request))
                : 0,
        );
    }

    public function clear($request)
    {
        parent::clear($request);
        $this->limiter->clear($this->lockKey($request));
        // The IP counter is deliberately kept: a success does not wipe the failures that came before it.
    }

    private function lockKey(Request $request): string
    {
        return $this->throttleKey($request).':lock';
    }

    private function ipKey(Request $request): string
    {
        return 'login-ip:'.$request->ip();
    }
}
