<?php

namespace App\Http\Requests\ExternalCases;

use App\Http\Requests\Disbursements\RejectCaseStudyRequest;

/** Rejection of a humanitarian case in a batch: the reason is mandatory, at most as long as the structure's. */
class RejectExternalCaseRequest extends ExternalCaseRequest
{
    protected function ability(): string
    {
        return 'reject';
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:'.RejectCaseStudyRequest::REASON_MAX]];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason.required' => __('disbursements.validation.reject_reason_required'),
            'reason.max' => __('disbursements.validation.reason_max', ['max' => RejectCaseStudyRequest::REASON_MAX]),
        ];
    }

    public function reason(): string
    {
        return trim((string) $this->validated('reason'));
    }
}
