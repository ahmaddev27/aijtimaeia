<?php

namespace App\Http\Requests\CaseStudies;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The national id travels in the body, never in the URL, so it stays out of access logs. A close name chosen on the
 * form is asked for by the person's key instead, since that person may have no usable national id.
 */
class LookupCasePersonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CaseStudiesCreate->value) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'national_id' => ['required_without:person_id', 'string', 'max:40'],
            'person_id' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'national_id' => (string) __('case_study_create.attributes.national_id'),
            'person_id' => (string) __('case_study_create.attributes.person_id'),
        ];
    }
}
