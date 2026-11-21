<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\RoleName;
use App\Models\User;

class UserPolicy
{
    /**
     * Managing accounts needs users.manage, and only a super admin may touch a super admin
     * (otherwise a manager could reset the password of the account above them).
     */
    public function manage(User $actor, User $target): bool
    {
        return $actor->can(Permission::UsersManage->value)
            && (! $target->hasRole(RoleName::SuperAdmin->value) || $actor->hasRole(RoleName::SuperAdmin->value));
    }
}
