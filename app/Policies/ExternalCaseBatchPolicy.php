<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\ExternalCaseBatch;
use App\Models\User;
use App\Support\GovernorateAccess;

/**
 * A batch follows the same governorate restriction as its requests (GovernorateAccess); the super admin passes
 * through Gate::before. Creating needs a governorate to work on: the user's own, or any one for a user who reaches all of them (#327).
 */
class ExternalCaseBatchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ExternalCasesView->value);
    }

    public function view(User $user, ExternalCaseBatch $batch): bool
    {
        return $this->allows($user, Permission::ExternalCasesView, $batch);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::ExternalCasesBatch->value) && GovernorateAccess::hasAny($user, Permission::ExternalCasesAllGovernorates);
    }

    public function print(User $user, ExternalCaseBatch $batch): bool
    {
        return $this->allows($user, Permission::ExternalCasesPrint, $batch);
    }

    public function export(User $user, ExternalCaseBatch $batch): bool
    {
        return $this->allows($user, Permission::ExternalCasesExport, $batch);
    }

    private function allows(User $user, Permission $permission, ExternalCaseBatch $batch): bool
    {
        return $user->can($permission->value) && GovernorateAccess::permits($user, Permission::ExternalCasesAllGovernorates, (int) $batch->governorate_id);
    }
}
