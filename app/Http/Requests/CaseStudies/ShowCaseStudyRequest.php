<?php

namespace App\Http\Requests\CaseStudies;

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
        return ['history_page' => ['nullable', 'integer', 'min:1', 'max:10000']];
    }

    public function historyPage(): int
    {
        return max(1, (int) $this->input('history_page', 1));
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
