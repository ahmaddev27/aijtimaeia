<?php

namespace App\Http\Requests\CaseStudies;

use App\Enums\Permission;
use App\Http\Requests\CaseStudies\Concerns\ChecksDisbursedDelete;
use App\Models\CaseStudy;
use Illuminate\Foundation\Http\FormRequest;

class ShowCaseStudyRequest extends FormRequest
{
    use ChecksDisbursedDelete;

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

    /** Replacing the person of a disbursed study needs what correcting its money needs. */
    public function canReplaceDisbursed(): bool
    {
        return $this->user()?->can('editDisbursement', CaseStudy::class) ?? false;
    }

    public function canDelete(): bool
    {
        return $this->user()?->can(Permission::CaseStudiesDelete->value) ?? false;
    }

    /** The letter button follows the print permission, which is separate from viewing. */
    public function canPrint(): bool
    {
        return $this->user()?->can(Permission::CaseStudiesPrint->value) ?? false;
    }
}
