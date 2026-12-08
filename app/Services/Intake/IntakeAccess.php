<?php

namespace App\Services\Intake;

use App\Enums\Permission;
use App\Models\User;
use App\Support\GovernorateAccess;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The governorate restriction of tickets and quotas. It is the member-requests restriction the switch already uses:
 * `member_requests.all_governorates` (the super admin through Gate::before) reaches every governorate, anyone else
 * only their own, and a user with no governorate reaches none.
 */
final class IntakeAccess
{
    public static function permits(User $user, int $governorateId): bool
    {
        return GovernorateAccess::permits($user, Permission::MemberRequestsAllGovernorates, $governorateId);
    }

    /** @throws AuthorizationException */
    public static function authorize(User $user, int $governorateId): void
    {
        self::permits($user, $governorateId) || throw new AuthorizationException;
    }
}
