<?php

namespace App\Listeners;

use App\Enums\AuditEvent;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Events\Dispatcher;

/**
 * Logs sign-in, failed sign-in, sign-out and lockout (FR-AUD-01). Only the internal user id and the address
 * are stored: never the password, and never the username that was typed (it may be someone else's).
 */
class AuditAuthSubscriber
{
    public function __construct(private readonly AuditLogger $logger) {}

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(Login::class, fn (Login $e) => $this->record(AuditEvent::Login, $this->idOf($e->user)));
        $events->listen(Failed::class, fn (Failed $e) => $this->record(AuditEvent::LoginFailed, $this->idOf($e->user)));
        $events->listen(Logout::class, fn (Logout $e) => $this->record(AuditEvent::Logout, $this->idOf($e->user)));
        $events->listen(Lockout::class, fn (Lockout $e) => $this->record(AuditEvent::Lockout, null));
    }

    // Failed and Logout can carry no user (unknown username, expired session).
    private function idOf(?Authenticatable $user): ?int
    {
        $id = $user?->getAuthIdentifier();

        return $id === null ? null : (int) $id;
    }

    private function record(AuditEvent $event, ?int $userId): void
    {
        $this->logger->auth($event, $userId, request()->ip());
    }
}
