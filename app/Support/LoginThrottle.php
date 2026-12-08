<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;

/**
 * Fortify's limiter hardcodes a 60 second window; the SRS asks for 5 failures then a 15 minute lock.
 * A second counter per IP stops one address from guessing across many usernames: 20 failures from it in
 * 15 minutes refuse every login from it for the rest of that window. Only failures count, so a shared
 * office address is not blocked by people who sign in correctly. A third counter per username across every
 * address (30 failures in an hour lock that username for 15 minutes) stops a guess that rotates its source; it is keyed
 * by a keyed hash of the normalized username, so the typed text is never stored in the cache.
 */
class LoginThrottle extends LoginRateLimiter
{
    public const MAX_ATTEMPTS = 5;

    public const LOCK_SECONDS = 900;

    public const MAX_IP_FAILURES = 20;

    public const MAX_USERNAME_FAILURES = 30;

    public const USERNAME_WINDOW_SECONDS = 3600;

    public function tooManyAttempts($request)
    {
        return $this->limiter->tooManyAttempts($this->lockKey($request), 1)
            || $this->limiter->tooManyAttempts($this->usernameLockKey($request), 1)
            || $this->limiter->tooManyAttempts($this->ipKey($request), self::MAX_IP_FAILURES);
    }

    public function increment($request)
    {
        $key = $this->throttleKey($request);

        $this->limiter->hit($key, self::LOCK_SECONDS);
        $this->limiter->hit($this->ipKey($request), self::LOCK_SECONDS);
        $this->hitUsername($request);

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
            $this->limiter->availableIn($this->usernameLockKey($request)),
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

    // The window counter keeps its first-failure expiry; the lock is its own key so it lasts a full 15 minutes.
    private function hitUsername(Request $request): void
    {
        $this->limiter->hit($this->usernameKey($request), self::USERNAME_WINDOW_SECONDS);

        if ($this->limiter->attempts($this->usernameKey($request)) >= self::MAX_USERNAME_FAILURES) {
            $this->limiter->hit($this->usernameLockKey($request), self::LOCK_SECONDS);
        }
    }

    private function usernameKey(Request $request): string
    {
        $username = Str::lower(trim((string) $request->input(Fortify::username())));

        return 'login-user:'.hash_hmac('sha256', $username, (string) config('app.key'));
    }

    private function usernameLockKey(Request $request): string
    {
        return $this->usernameKey($request).':lock';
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
