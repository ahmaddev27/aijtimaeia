<?php

namespace App\Listeners;

use App\Enums\AuditEvent;
use App\Services\Audit\AuditLogger;
use App\Support\TwoFactorThrottle;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Events\Dispatcher;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;

/**
 * Feeds the 2FA challenge counters (FR-AUTH lockout): a wrong authenticator or recovery code counts as a failure, and
 * the failure that starts a lock is audited as a lockout with the internal user id and the address only.
 */
class ThrottleTwoFactorFailures
{
    public function __construct(
        private readonly TwoFactorThrottle $throttle,
        private readonly AuditLogger $logger,
    ) {}

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(TwoFactorAuthenticationFailed::class, fn (TwoFactorAuthenticationFailed $e) => $this->failed($e->user));
        $events->listen(ValidTwoFactorAuthenticationCodeProvided::class, fn (ValidTwoFactorAuthenticationCodeProvided $e) => $this->throttle->clear((int) $e->user->getAuthIdentifier()));
    }

    private function failed(Authenticatable $user): void
    {
        $id = (int) $user->getAuthIdentifier();

        if ($this->throttle->recordFailure($id)) {
            $this->logger->auth(AuditEvent::Lockout, $id, request()->ip(), 'two_factor');
        }
    }
}
