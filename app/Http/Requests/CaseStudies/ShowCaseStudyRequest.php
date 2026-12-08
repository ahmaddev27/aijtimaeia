<?php

namespace App\Http\Requests\CaseStudies;

use App\Enums\CaseStudyStatus;
use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;

class ShowCaseStudyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CaseStudiesView->value) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [];
    }

    public function canUpdate(): bool
    {
        return $this->user()?->can(Permission::CaseStudiesUpdate->value) ?? false;
    }

    public function canDelete(): bool
    {
        return $this->user()?->can(Permission::CaseStudiesDelete->value) ?? false;
    }

    /**
     * The «طباعة مراسلة» button: the permission, an amount and a status other than rejected. The server checks all
     * of it again when the letter is made.
     *
     * @param  array<string, mixed>  $study
     */
    public function canCorrespond(array $study): bool
    {
        return ($this->user()?->can(Permission::CorrespondencesCreate->value) ?? false)
            && ($study['amount'] ?? null) !== null
            && ($study['status'] ?? null) !== CaseStudyStatus::Rejected->value;
    }

    /** The letter button follows the print permission, which is separate from viewing. */
    public function canPrint(): bool
    {
        return $this->user()?->can(Permission::CaseStudiesPrint->value) ?? false;
    }
}
