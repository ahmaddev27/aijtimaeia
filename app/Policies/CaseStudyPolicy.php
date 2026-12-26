<?php

namespace App\Policies;

use App\Enums\CaseStudyStatus;
use App\Enums\Permission;
use App\Models\CaseStudy;
use App\Models\User;

/**
 * Who may change a study's status. Whether the study is in a state that allows it is the transition rule
 * (CaseStudyStatus::canTransitionTo), which answers 422 with the current status rather than a 403.
 */
class CaseStudyPolicy
{
    public function approve(User $user, CaseStudy $study): bool
    {
        return $user->can(Permission::DisbursementsApprove->value);
    }

    public function reject(User $user, CaseStudy $study): bool
    {
        return $user->can(Permission::DisbursementsReject->value);
    }

    public function revert(User $user, CaseStudy $study): bool
    {
        return $user->can(Permission::DisbursementsRevert->value);
    }

    /**
     * Correcting the money of a disbursed study (amount, currency, line, date) is a revert and a new disbursement in
     * one step, so it needs both permissions besides the one to edit. No study is needed: the service checks the status.
     */
    public function editDisbursement(User $user): bool
    {
        return $user->can(Permission::CaseStudiesUpdate->value)
            && $user->can(Permission::DisbursementsRevert->value)
            && $user->can(Permission::DisbursementsApprove->value);
    }

    /**
     * A disbursed study takes back money that was paid out, so it needs the permission to revert a disbursement as
     * well as the one to delete; a pending or rejected study needs the delete permission only.
     */
    public function delete(User $user, CaseStudy $study): bool
    {
        if (! $user->can(Permission::CaseStudiesDelete->value)) {
            return false;
        }

        return $study->status !== CaseStudyStatus::Disbursed || $this->deleteDisbursed($user);
    }

    /** Whether the user may delete a disbursed study at all (no study needed): the one rule the screens' flags read. */
    public function deleteDisbursed(User $user): bool
    {
        return $user->can(Permission::CaseStudiesDelete->value) && $user->can(Permission::DisbursementsRevert->value);
    }
}
