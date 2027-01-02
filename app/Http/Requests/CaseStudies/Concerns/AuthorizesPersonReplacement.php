<?php

namespace App\Http\Requests\CaseStudies\Concerns;

use App\Enums\CaseStudyStatus;
use App\Enums\Permission;
use App\Models\CaseStudy;

/** «استبدال الاسم» needs the edit permission, and on a disbursed study what correcting its money needs. */
trait AuthorizesPersonReplacement
{
    /** The study is read first, so one that is gone answers 404 and not a 403. */
    public function authorize(): bool
    {
        $study = CaseStudy::query()->whereKey($this->route('caseStudy'))->firstOrFail(['id', 'status']);
        $user = $this->user();

        return $user !== null
            && $user->can(Permission::CaseStudiesUpdate->value)
            && ($study->status !== CaseStudyStatus::Disbursed || $user->can('editDisbursement', CaseStudy::class));
    }
}
