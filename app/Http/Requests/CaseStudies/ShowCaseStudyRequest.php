<?php

namespace App\Http\Requests\CaseStudies;

use App\Enums\Permission;
use App\Http\Requests\CaseStudies\Concerns\ChecksDisbursedDelete;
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
