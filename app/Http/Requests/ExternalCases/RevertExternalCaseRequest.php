<?php

namespace App\Http\Requests\ExternalCases;

use App\Http\Requests\Disbursements\RevertCaseStudyRequest;

/** The admin's revert of a disbursed or rejected humanitarian case back to its batch: the reason is mandatory. */
class RevertExternalCaseRequest extends ExternalCaseRequest
{
    protected function ability(): string
    {
        return 'revert';
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:'.RevertCaseStudyRequest::REASON_MAX]];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason.required' => __('disbursements.validation.revert_reason_required'),
            'reason.max' => __('disbursements.validation.reason_max', ['max' => RevertCaseStudyRequest::REASON_MAX]),
        ];
    }

    public function reason(): string
    {
        return trim((string) $this->validated('reason'));
    }
}
