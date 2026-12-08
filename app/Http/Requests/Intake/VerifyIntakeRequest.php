<?php

namespace App\Http\Requests\Intake;

use App\Services\CaseStudies\CaseStudyFieldRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The two fields of the check. Only their presence is validated here: a number or an id of the wrong shape must get
 * the same answer as a wrong one, so the shape is judged by the verification itself.
 */
class VerifyIntakeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'national_id' => ['required', 'string', 'max:40'],
            'code' => ['required', 'string', 'max:20'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('intake_public.attributes');
    }

    public function nationalId(): string
    {
        return (string) $this->validated('national_id');
    }

    public function code(): string
    {
        return (string) $this->validated('code');
    }

    /** Arabic-Indic digits and stray spaces are accepted in both fields. */
    protected function prepareForValidation(): void
    {
        $merge = [];
        foreach (['national_id', 'code'] as $field) {
            is_string($this->input($field)) && $merge[$field] = preg_replace('/\s+/u', '', CaseStudyFieldRules::plainNumber($this->input($field)));
        }

        $this->merge($merge);
    }
}
