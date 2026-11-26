<?php

namespace App\Services\CaseStudies;

use App\Enums\Currency;
use App\Enums\Gender;
use App\Enums\HousingType;
use App\Enums\MaritalStatus;
use Illuminate\Validation\Rule;

/**
 * The validation of the fields of a case study (FR-CS-04), kept in one place so the create and the edit requests
 * enforce the same list. The person's own fields have their rules here too, under the `person.` prefix.
 */
final class CaseStudyFieldRules
{
    public const MAX_AMOUNT = '9999999999.99';

    /** The columns of the person the form can fill or change. */
    public const PERSON_FIELDS = [
        'full_name', 'gender', 'birth_date', 'marital_status', 'address', 'phone_primary',
        'governorate_id', 'sector_id', 'region_id', 'org_task_id',
    ];

    /** @return array<string, array<int, mixed>> */
    public static function studyRules(): array
    {
        $rented = HousingType::Rented->value;

        return [
            'task_title' => ['nullable', 'string', 'max:255'],
            'family_size' => ['required', 'integer', 'between:1,99'],
            'housing_type' => ['required', Rule::enum(HousingType::class)],
            'housing_condition' => ['nullable', 'string', 'max:255'],
            'rent_amount' => ["required_if:housing_type,{$rented}", "prohibited_unless:housing_type,{$rented}", 'nullable', 'numeric', 'gt:0', 'max:'.self::MAX_AMOUNT],
            'rent_currency' => ["required_if:housing_type,{$rented}", "prohibited_unless:housing_type,{$rented}", 'nullable', Rule::enum(Currency::class)],
            'case_description' => ['required', 'string', 'max:5000'],
        ];
    }

    /** The amount is entered once, when the study is marked as disbursed. */
    public const DISBURSEMENT_FIELDS = ['amount', 'currency'];

    /** @return array<string, array<int, mixed>> */
    public static function disbursementRules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'gt:0', 'max:'.self::MAX_AMOUNT],
            'currency' => ['required', Rule::enum(Currency::class)],
        ];
    }

    /** @return array<string, array<int, mixed>> */
    public static function personRules(): array
    {
        return [
            'person' => ['required', 'array'],
            'person.full_name' => ['nullable', 'string', 'max:190'],
            'person.national_id' => ['nullable', 'string', 'max:40'],
            'person.gender' => ['required', Rule::enum(Gender::class)],
            'person.birth_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'person.marital_status' => ['required', Rule::enum(MaritalStatus::class)],
            'person.address' => ['nullable', 'string', 'max:255'],
            'person.phone_primary' => ['nullable', 'string', 'max:30'],
            'person.governorate_id' => ['nullable', 'integer', 'exists:governorates,id'],
            'person.sector_id' => ['nullable', 'integer', 'exists:sectors,id'],
            'person.region_id' => ['nullable', 'integer', 'exists:regions,id'],
            'person.org_task_id' => ['nullable', 'integer', 'exists:org_tasks,id'],
        ];
    }

    /** @return array<string, string> the Arabic field names of both lists */
    public static function attributes(): array
    {
        return (array) __('case_study_create.attributes');
    }
}
