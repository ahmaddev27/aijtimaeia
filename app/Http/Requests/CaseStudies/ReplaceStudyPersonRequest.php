<?php

namespace App\Http\Requests\CaseStudies;

use App\Http\Requests\CaseStudies\Concerns\AuthorizesPersonReplacement;
use Illuminate\Foundation\Http\FormRequest;

/** The chosen person and the one the page showed, both by internal id. */
class ReplaceStudyPersonRequest extends FormRequest
{
    use AuthorizesPersonReplacement;

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'person_id' => ['required', 'integer', 'min:1', 'exists:persons,id'],
            'seen_person_id' => ['required', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['person_id.exists' => (string) __('case_study_person.errors.unknown')];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('case_study_person.attributes');
    }
}
