<?php

namespace App\Policies;

use App\Enums\ExternalCaseStatus;
use App\Enums\Permission;
use App\Models\ExternalCase;
use App\Models\User;
use App\Support\GovernorateAccess;

/**
 * Every ability needs its permission and the governorate restriction (GovernorateAccess); the super admin passes
 * through Gate::before. A user with no governorate and no `external_cases.all_governorates` is refused every
 * ability that names a case, and cannot create or export. viewAny only checks the permission: the list itself
 * is cut by ExternalCaseRepository::visibleTo, so such a user gets an empty page rather than a 403.
 *
 * Gate::before lets the super admin skip every check here, the status check of `update` included. For that
 * reason the service layer (#205) enforces the status rules itself and never relies on this policy alone.
 */
class ExternalCasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ExternalCasesView->value);
    }

    public function view(User $user, ExternalCase $case): bool
    {
        return $this->allows($user, Permission::ExternalCasesView, $case);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::ExternalCasesCreate->value) && GovernorateAccess::hasAny($user, Permission::ExternalCasesAllGovernorates);
    }

    /** Only while the governorate has not decided yet. */
    public function update(User $user, ExternalCase $case): bool
    {
        return $case->status === ExternalCaseStatus::PendingGovernorate
            && $this->allows($user, Permission::ExternalCasesUpdate, $case);
    }

    public function delete(User $user, ExternalCase $case): bool
    {
        return $this->allows($user, Permission::ExternalCasesDelete, $case);
    }

    public function review(User $user, ExternalCase $case): bool
    {
        return $this->allows($user, Permission::ExternalCasesReview, $case);
    }

    public function print(User $user, ExternalCase $case): bool
    {
        return $this->allows($user, Permission::ExternalCasesPrint, $case);
    }

    public function export(User $user): bool
    {
        return $user->can(Permission::ExternalCasesExport->value) && GovernorateAccess::hasAny($user, Permission::ExternalCasesAllGovernorates);
    }

    /** The approval screen's card: the screen's own permission plus the governorate, so a direct URL is a 403. */
    public function viewDisbursement(User $user, ExternalCase $case): bool
    {
        return $this->allows($user, Permission::DisbursementsView, $case);
    }

    /** Whether the case is in a batch and in the right status is the service's rule (a 422), not this policy's. */
    public function disburse(User $user, ExternalCase $case): bool
    {
        return $this->allows($user, Permission::DisbursementsApprove, $case);
    }

    public function reject(User $user, ExternalCase $case): bool
    {
        return $this->allows($user, Permission::DisbursementsReject, $case);
    }

    /** The same permission the structure's revert uses, which only the admin holds. */
    public function revert(User $user, ExternalCase $case): bool
    {
        return $this->allows($user, Permission::DisbursementsRevert, $case);
    }

    private function allows(User $user, Permission $permission, ExternalCase $case): bool
    {
        return $user->can($permission->value) && GovernorateAccess::permits($user, Permission::ExternalCasesAllGovernorates, (int) $case->governorate_id);
    }
}
