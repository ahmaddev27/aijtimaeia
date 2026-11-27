<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\RoleName;
use App\Models\User;
use App\Services\PermissionService;

class UserPolicy
{
    public function __construct(private readonly PermissionService $permissions) {}

    /**
     * Managing accounts needs users.manage. Only a super admin may touch a super admin, and anyone else
     * may touch only an account whose access (roles plus direct permissions) they hold in full:
     * otherwise a manager could reset the password of, or sign in as, an account above them.
     */
    public function manage(User $actor, User $target): bool
    {
        if (! $actor->can(Permission::UsersManage->value)) {
            return false;
        }

        if ($actor->hasRole(RoleName::SuperAdmin->value)) {
            return true;
        }

        return ! $target->hasRole(RoleName::SuperAdmin->value)
            && $this->permissions->missing($actor, $this->permissions->namesFor($target)) === [];
    }
}
