<?php

namespace App\Http\Requests\Disbursements;

use Illuminate\Foundation\Http\FormRequest;

class ApproveCaseStudyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route permission middleware and CaseStudyPolicy decide
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['confirm' => ['required', 'accepted']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'confirm.required' => __('disbursements.validation.confirm'),
            'confirm.accepted' => __('disbursements.validation.confirm'),
        ];
    }
}
