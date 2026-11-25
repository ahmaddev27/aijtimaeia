<?php

namespace App\Http\Requests\Disbursements;

use Illuminate\Foundation\Http\FormRequest;

class RevertCaseStudyRequest extends FormRequest
{
    public const REASON_MAX = 500;

    public function authorize(): bool
    {
        return true; // the route permission middleware and CaseStudyPolicy decide
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:'.self::REASON_MAX]];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason.required' => __('disbursements.validation.revert_reason_required'),
            'reason.max' => __('disbursements.validation.reason_max', ['max' => self::REASON_MAX]),
        ];
    }
}
