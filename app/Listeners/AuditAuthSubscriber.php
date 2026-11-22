<?php

namespace App\Listeners;

use App\Enums\AuditEvent;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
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
        $events->listen(Login::class, fn (Login $e) => $this->record(AuditEvent::Login, $e->user->getAuthIdentifier()));
        $events->listen(Failed::class, fn (Failed $e) => $this->record(AuditEvent::LoginFailed, $e->user->getAuthIdentifier()));
        $events->listen(Logout::class, fn (Logout $e) => $this->record(AuditEvent::Logout, $e->user->getAuthIdentifier()));
        $events->listen(Lockout::class, fn (Lockout $e) => $this->record(AuditEvent::Lockout, null));
    }

    private function record(AuditEvent $event, mixed $userId): void
    {
        $this->logger->auth($event, $userId === null ? null : (int) $userId, request()->ip());
    }
}
