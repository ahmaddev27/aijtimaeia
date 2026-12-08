<?php

namespace App\Support;

use Illuminate\Cache\RateLimiter;

/**
 * Counts failed 2FA challenge answers (an authenticator code or a recovery code) per user, the way LoginThrottle
 * counts password failures: 5 failures lock the challenge for 15 minutes, and 10 failures in an hour lock it until
 * the hour counter expires. Only failures count, and keys hold the internal user id only.
 */
class TwoFactorThrottle
{
    public const MAX_ATTEMPTS = LoginThrottle::MAX_ATTEMPTS;

    public const LOCK_SECONDS = LoginThrottle::LOCK_SECONDS;

    public const MAX_HOURLY_FAILURES = 10;

    public const HOUR_SECONDS = 3600;

    public function __construct(private readonly RateLimiter $limiter) {}

    /** Counts one failure and says whether it started a lock (the caller audits that). */
    public function recordFailure(int $userId): bool
    {
        $this->limiter->hit($this->failKey($userId), self::LOCK_SECONDS);
        $this->limiter->hit($this->hourKey($userId), self::HOUR_SECONDS);

        if ($this->limiter->attempts($this->failKey($userId)) === self::MAX_ATTEMPTS) {
            $this->limiter->hit($this->lockKey($userId), self::LOCK_SECONDS);

            return true;
        }

        return $this->limiter->attempts($this->hourKey($userId)) === self::MAX_HOURLY_FAILURES;
    }

    /** A correct answer clears the short counter only; the hourly one keeps the failures that came before it. */
    public function clear(int $userId): void
    {
        $this->limiter->clear($this->failKey($userId));
    }

    /** Seconds until the challenge opens again, 0 when it is open. */
    public function availableIn(int $userId): int
    {
        $hourly = $this->limiter->tooManyAttempts($this->hourKey($userId), self::MAX_HOURLY_FAILURES)
            ? $this->limiter->availableIn($this->hourKey($userId))
            : 0;

        return max($this->limiter->availableIn($this->lockKey($userId)), $hourly);
    }

    private function failKey(int $userId): string
    {
        return 'two-factor-fail:'.$userId;
    }

    private function hourKey(int $userId): string
    {
        return 'two-factor-hour:'.$userId;
    }

    private function lockKey(int $userId): string
    {
        return 'two-factor-lock:'.$userId;
    }
}
