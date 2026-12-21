<?php

namespace App\Http\Requests\CaseStudies\Concerns;

use App\Models\CaseStudy;

/** The one place a request asks whether the user may delete a disbursed study (CaseStudyPolicy::deleteDisbursed). */
trait ChecksDisbursedDelete
{
    public function canDeleteDisbursed(): bool
    {
        return $this->user()?->can('deleteDisbursed', CaseStudy::class) ?? false;
    }
}
