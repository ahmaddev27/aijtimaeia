<?php

namespace App\Listeners;

use App\Models\User;
use App\Repositories\Contracts\UserRepository;
use Illuminate\Auth\Events\Login;
use Illuminate\Events\Dispatcher;

/**
 * Writes `users.last_login_at` on every successful sign-in (a password login, the second factor and a session restored
 * from the «تذكرني» cookie alike), so the user and governorate-account lists can say when someone last came in (#327).
 * It is separate from the audit subscriber: that one records history, this one keeps the latest value.
 */
class RecordLastLogin
{
    public function __construct(private readonly UserRepository $users) {}

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(Login::class, fn (Login $event) => $event->user instanceof User && $this->users->recordLogin($event->user, now()));
    }
}
