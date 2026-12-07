<?php

namespace App\Support;

use App\Enums\Permission;
use App\Models\User;

/**
 * The governorate restriction of a section: a user holding the section's "all governorates" permission
 * (the super admin included, through Gate::before) reaches every governorate, anyone else only their own, and a
 * user with no governorate reaches none. Each section passes its own permission (`external_cases.all_governorates`,
 * `member_requests.all_governorates`), so the policies, the repositories and the services ask here and cannot disagree.
 */
final class GovernorateAccess
{
    public static function seesAll(User $user, Permission $allGovernorates): bool
    {
        return $user->can($allGovernorates->value);
    }

    /** True when the user reaches at least one governorate. */
    public static function hasAny(User $user, Permission $allGovernorates): bool
    {
        return self::seesAll($user, $allGovernorates) || $user->governorate_id !== null;
    }

    public static function permits(User $user, Permission $allGovernorates, int $governorateId): bool
    {
        return self::seesAll($user, $allGovernorates)
            || ($user->governorate_id !== null && (int) $user->governorate_id === $governorateId);
    }
}
