<?php

namespace App\Http\Requests\CaseStudies;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;

/** The typed name travels in the body, never in the URL, so it stays out of access logs. */
class CloseNamesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CaseStudiesCreate->value) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:190']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => (string) __('case_study_create.attributes.person.full_name')];
    }
}
