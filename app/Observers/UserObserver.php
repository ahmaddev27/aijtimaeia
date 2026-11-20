<?php

namespace App\Observers;

use App\Models\User;
use App\Services\SuperAdminService;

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
    }

    public function deleting(User $user): void
    {
        $this->superAdmins->ensureNotLast($user);
    }
}
