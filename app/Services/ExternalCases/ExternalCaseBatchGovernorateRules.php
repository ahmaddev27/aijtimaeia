<?php

namespace App\Services\ExternalCases;

use App\Enums\Permission;
use App\Models\User;
use App\Support\GovernorateAccess;

/**
 * Which governorate a new batch is made for (#327). A user bound to a governorate who cannot reach all of them
 * is locked to their own; a user who reaches all governorates (the super admin included) works on the one they name,
 * falling back to their own when they have one. A batch is always one governorate.
 */
class ExternalCaseBatchGovernorateRules
{
    public function resolve(User $user, ?int $requested): ?int
    {
        $own = $user->governorate_id === null ? null : (int) $user->governorate_id;

        if (! GovernorateAccess::seesAll($user, Permission::ExternalCasesAllGovernorates)) {
            return $own;
        }

        return $requested ?? $own;
    }

    public function canChoose(User $user): bool
    {
        return GovernorateAccess::seesAll($user, Permission::ExternalCasesAllGovernorates);
    }
}
