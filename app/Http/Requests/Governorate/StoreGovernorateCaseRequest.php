<?php

namespace App\Http\Requests\Governorate;

use App\Enums\Gender;
use App\Enums\MaritalStatus;
use App\Services\CaseStudies\CaseStudyFieldRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * The manual add (#263): the national id, the case fields, and the person's fields. For a person of the registry the
 * fields that were changed correct the record; for an id outside the registry they all make the new person.
 */
class StoreGovernorateCaseRequest extends FormRequest
{
    private const NUMERIC_FIELDS = ['family_size', 'rent_amount'];

    public function authorize(): bool
    {
        return $this->user()?->can('member_requests.add') === true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'national_id' => ['required', 'string', 'max:30'],
            'corrected_national_id' => ['nullable', 'string', 'max:30'],
            'outside' => ['nullable', 'boolean'],
            'gender' => ['nullable', Rule::enum(Gender::class)],
            'marital_status' => ['nullable', Rule::enum(MaritalStatus::class)],
            ...Arr::only(CaseStudyFieldRules::personFieldRules(), ['full_name', 'birth_date', 'address', 'phone_primary']),
            ...CaseStudyFieldRules::studyRules(),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [...CaseStudyFieldRules::attributes(), ...(array) __('governorate_cases.attributes')];
    }

    /** @return array<string, mixed> */
    public function caseInput(): array
    {
        return $this->validated();
    }

    protected function prepareForValidation(): void
    {
        $merge = [];
        foreach (self::NUMERIC_FIELDS as $field) {
            is_string($this->input($field)) && $merge[$field] = CaseStudyFieldRules::plainNumber($this->input($field));
        }

        $this->merge($merge);
    }
}
