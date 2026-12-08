<?php

namespace App\Services\ExternalCases;

use App\Enums\Gender;
use App\Enums\MaritalStatus;
use App\Services\CaseStudies\CaseStudyFieldRules;
use App\Support\BusinessTime;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/** The validation of the entry form, shared by the create and the edit requests. The case fields reuse the structure section's rules. */
final class ExternalCaseFieldRules
{
    /** The columns of the external person the form fills or changes. */
    public const PERSON_FIELDS = ['full_name', 'gender', 'birth_date', 'marital_status', 'phone', 'governorate_id', 'address'];

    /** @return array<string, array<int, mixed>> the request's own fields: the study rules without the task, plus the amount */
    public static function caseRules(): array
    {
        return [
            ...Arr::except(CaseStudyFieldRules::studyRules(), 'task_title'),
            ...CaseStudyFieldRules::disbursementRules(),
        ];
    }

    /** @return array<string, array<int, mixed>> */
    public static function personRules(): array
    {
        return [
            'person' => ['required', 'array'],
            'person.full_name' => ['required', 'string', 'max:190'],
            'person.gender' => ['required', Rule::enum(Gender::class)],
            'person.birth_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.BusinessTime::today()->toDateString(), 'after:1900-01-01'],
            'person.marital_status' => ['required', Rule::enum(MaritalStatus::class)],
            'person.phone' => ['nullable', 'string', 'max:30'],
            'person.governorate_id' => ['required', 'integer', Rule::exists('governorates', 'id')->where('is_active', true)],
            'person.address' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        return (array) __('external_cases.attributes');
    }
}
