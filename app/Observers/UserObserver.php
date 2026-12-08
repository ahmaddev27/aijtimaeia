<?php

namespace App\Observers;

use App\Models\User;
use App\Services\SuperAdminService;
use Illuminate\Support\Str;

/**
 * Backstop: whichever code path deactivates or deletes a user, the last
 * active super admin is protected (SRS FR-USR-09).
 */
class UserObserver
{
    public function __construct(private readonly SuperAdminService $superAdmins) {}

    public function updating(User $user): void
    {
        if ($user->isDirty('is_active') && ! $user->is_active) {
            $this->superAdmins->ensureNotLast($user);
        }

        $this->cycleRememberTokenWhenAccessIsReset($user);
    }

    // Whichever path changes the password, wipes the 2FA secret or disables the account, every remembered device is
    // dropped: the old «تذكرني» cookies no longer match the token.
    private function cycleRememberTokenWhenAccessIsReset(User $user): void
    {
        $reset = $user->isDirty('password')
            || ($user->isDirty('is_active') && ! $user->is_active)
            || ($user->isDirty('two_factor_secret') && $user->two_factor_secret === null);

        if ($reset && ! $user->isDirty('remember_token')) {
            $user->remember_token = Str::random(60);
        }
    }

    public function deleting(User $user): void
    {
        $this->superAdmins->ensureNotLast($user);
    }
}
