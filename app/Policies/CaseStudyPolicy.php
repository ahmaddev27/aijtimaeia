<?php

namespace App\Policies;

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
}
