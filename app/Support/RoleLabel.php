<?php

namespace App\Support;

use App\Enums\RoleName;

final class RoleLabel
{
    /** Built-in roles have an Arabic label; a role an admin created is shown by its own name. */
    public static function for(string $roleName): string
    {
        return RoleName::tryFrom($roleName)?->label() ?? $roleName;
    }
}
