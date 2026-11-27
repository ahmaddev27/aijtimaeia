<?php

namespace App\Services;

use App\Enums\Permission;
use App\Enums\RoleName;
use App\Models\User;

class PermissionService
{
    /**
     * Permission keys the UI uses to show or hide menus and buttons.
     * The server still checks every route; this only drives visibility.
     *
     * @return list<string>
     */
    public function namesFor(?User $user): array
    {
        if ($user === null) {
            return [];
        }

        if ($user->hasRole(RoleName::SuperAdmin->value)) {
            return Permission::values();
        }

        return $user->getAllPermissions()->pluck('name')->values()->all();
    }

    /**
     * What `$needed` holds beyond what `$holder` has (roles plus direct). Empty means the holder covers it all.
     * The super admin covers everything.
     *
     * @param  list<string>  $needed
     * @return list<string>
     */
    public function missing(User $holder, array $needed): array
    {
        return array_values(array_diff($needed, $this->namesFor($holder)));
    }
}
