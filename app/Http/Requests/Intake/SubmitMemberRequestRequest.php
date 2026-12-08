<?php

namespace App\Http\Requests\Intake;

use App\Services\CaseStudies\CaseStudyFieldRules;
use App\Services\Intake\MemberRequestData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;

/** The public form: the case-study field rules of the staff form, applied to the fields a member may fill. */
class SubmitMemberRequestRequest extends FormRequest
{
    private const NUMERIC_FIELDS = ['family_size', 'rent_amount', 'phone_primary'];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $person = Arr::only(CaseStudyFieldRules::personFieldRules(), MemberRequestData::PERSON_FIELDS);
        $person['full_name'] = ['required', 'string', 'max:190'];

        return [...$person, ...CaseStudyFieldRules::studyRules()];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        $flat = [];
        foreach (CaseStudyFieldRules::attributes() as $key => $label) {
            $flat[str_replace('person.', '', $key)] = $label;
        }

        return $flat;
    }

    public function toData(): MemberRequestData
    {
        $keys = [...MemberRequestData::PERSON_FIELDS, ...array_keys(CaseStudyFieldRules::studyRules())];

        return new MemberRequestData([...array_fill_keys($keys, null), ...Arr::only($this->validated(), $keys)]);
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
