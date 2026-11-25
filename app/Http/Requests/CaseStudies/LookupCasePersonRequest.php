<?php

namespace App\Http\Requests\CaseStudies;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;

/** The national id travels in the body, never in the URL, so it stays out of access logs. */
class LookupCasePersonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CaseStudiesCreate->value) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['national_id' => ['required', 'string', 'max:40']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['national_id' => (string) __('case_study_create.attributes.national_id')];
    }
}
