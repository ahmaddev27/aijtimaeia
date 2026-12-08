<?php

namespace App\Listeners;

use App\Enums\AuditEvent;
use App\Models\User;
use App\Repositories\Contracts\UserRepository;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Auth;

/**
 * Logs sign-in, failed sign-in, sign-out and lockout (FR-AUD-01). Only the internal user id and the address
 * are stored: never the password, and never the username that was typed (it may be someone else's).
 */
class AuditAuthSubscriber
{
    public function __construct(
        private readonly AuditLogger $logger,
        private readonly UserRepository $users,
    ) {}

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(Login::class, fn (Login $e) => $this->recordLogin($e));
        $events->listen(Failed::class, fn (Failed $e) => $this->record(AuditEvent::LoginFailed, $this->failedUserId($e)));
        $events->listen(Logout::class, fn (Logout $e) => $this->record(AuditEvent::Logout, $this->idOf($e->user)));
        $events->listen(Lockout::class, fn (Lockout $e) => $this->record(AuditEvent::Lockout, null));
    }

    // Fortify's custom authenticator reports a failure without a user, so the account is found by the typed
    // username here. Only its id is kept: the typed text and the password are never stored.
    private function failedUserId(Failed $event): ?int
    {
        $typed = $event->credentials['username'] ?? null;

        return $this->idOf($event->user) ?? (is_string($typed) ? $this->idOf($this->users->findByUsername($typed)) : null);
    }

    // Failed and Logout can carry no user (unknown username, expired session).
    private function idOf(?Authenticatable $user): ?int
    {
        $id = $user?->getAuthIdentifier();

        return $id === null ? null : (int) $id;
    }

    // A session restored from the «تذكرني» cookie is a login too, labelled so it is not mistaken for a password login.
    // A deactivated account gets no session (EnsureAccountIsActive), so nothing is logged for it.
    private function recordLogin(Login $event): void
    {
        $restored = Auth::guard($event->guard)->viaRemember();

        if ($restored && $event->user instanceof User && ! $event->user->is_active) {
            return;
        }

        $this->record(AuditEvent::Login, $this->idOf($event->user), $restored ? 'remember' : null);
    }

    private function record(AuditEvent $event, ?int $userId, ?string $method = null): void
    {
        $this->logger->auth($event, $userId, request()->ip(), $method);
    }
}
