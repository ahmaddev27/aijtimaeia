<?php

namespace App\Support;

use App\Enums\Permission;
use App\Models\User;

/**
 * The governorate restriction of the external-cases section: a user holding `external_cases.all_governorates`
 * (the super admin included, through Gate::before) reaches every governorate, anyone else only their own, and a
 * user with no governorate reaches none. The policy and the repository both ask here, so they cannot disagree.
 */
final class GovernorateAccess
{
    public static function seesAll(User $user): bool
    {
        return $user->can(Permission::ExternalCasesAllGovernorates->value);
    }

    /** True when the user reaches at least one governorate. */
    public static function hasAny(User $user): bool
    {
        return self::seesAll($user) || $user->governorate_id !== null;
    }

    public static function permits(User $user, int $governorateId): bool
    {
        return self::seesAll($user) || ($user->governorate_id !== null && (int) $user->governorate_id === $governorateId);
    }
}
