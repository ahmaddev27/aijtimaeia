<?php

namespace App\Http\Requests\CaseStudies;

use App\Http\Requests\CaseStudies\Concerns\AuthorizesPersonReplacement;
use Illuminate\Foundation\Http\FormRequest;

/** The typed name travels in the body, never in the URL, so it stays out of access logs. */
class SearchStudyPersonRequest extends FormRequest
{
    use AuthorizesPersonReplacement;

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:190']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('case_study_person.attributes');
    }
}
