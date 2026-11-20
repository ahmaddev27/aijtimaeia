<?php

namespace App\Support;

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
        return $this->limiter->tooManyAttempts($this->throttleKey($request), self::MAX_ATTEMPTS);
    }

    public function increment($request)
    {
        $this->limiter->hit($this->throttleKey($request), self::LOCK_SECONDS);
    }
}
