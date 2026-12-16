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

    private const MULTILINE_FIELD = 'case_description';

    /** The public pages send no Referer, so "back" would be the start page, which shows no field error. */
    protected $redirectRoute = 'intake.public.form';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $person = Arr::only(CaseStudyFieldRules::personFieldRules(), MemberRequestData::PERSON_FIELDS);
        $person['full_name'] = ['required', 'string', 'max:190'];
        $person['phone_primary'] = ['nullable', 'string', 'max:30', 'regex:/^[0-9+\- ]+$/D'];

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
        foreach ($this->only(array_keys($this->rules())) as $field => $value) {
            is_string($value) && $merge[$field] = $this->cleaned($merge[$field] ?? $value, $field === self::MULTILINE_FIELD);
        }

        $this->merge($merge);
    }

    /**
     * Text from the public form is untrusted: bidi overrides and isolates (they reorder what a reader sees) and control
     * characters are removed. The joiners (ZWNJ, ZWJ) and the direction marks (LRM, RLM) that Arabic text uses stay.
     * Only the long description keeps its line breaks.
     */
    private function cleaned(string $value, bool $keepNewlines): string
    {
        $text = (string) preg_replace('/[\x{202A}-\x{202E}\x{2066}-\x{2069}\x{0080}-\x{009F}]/u', '', $value);
        $text = $keepNewlines ? str_replace("\r\n", "\n", $text) : $text;

        return (string) preg_replace($keepNewlines ? '/[\x00-\x09\x0B-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/', '', $text);
    }
}
