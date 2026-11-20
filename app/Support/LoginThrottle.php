<?php

namespace App\Support;

use Illuminate\Http\Request;
use Laravel\Fortify\LoginRateLimiter;

/**
 * Fortify's limiter hardcodes a 60 second window; the SRS asks for 5 failures then a 15 minute lock.
 */
class LoginThrottle extends LoginRateLimiter
{
    public const MAX_ATTEMPTS = 5;

    public const LOCK_SECONDS = 900;

    public function tooManyAttempts($request)
    {
        return $this->limiter->tooManyAttempts($this->lockKey($request), 1);
    }

    public function increment($request)
    {
        $key = $this->throttleKey($request);

        $this->limiter->hit($key, self::LOCK_SECONDS);

        // The counter's expiry is fixed by the first failure, so the lock gets its own key that
        // starts at the failure that reached the limit and lasts the full window from that moment.
        if ($this->limiter->attempts($key) >= self::MAX_ATTEMPTS) {
            $this->limiter->hit($this->lockKey($request), self::LOCK_SECONDS);
        }
    }

    public function availableIn($request)
    {
        return $this->limiter->availableIn($this->lockKey($request));
    }

    public function clear($request)
    {
        parent::clear($request);
        $this->limiter->clear($this->lockKey($request));
    }

    private function lockKey(Request $request): string
    {
        return $this->throttleKey($request).':lock';
    }
}
