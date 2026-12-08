<?php

namespace App\Http\Requests\ExternalCases;

use App\Enums\ExternalCaseStatus;
use Illuminate\Validation\Rule;

/** The governorate's decision on one request: authorized by ExternalCasePolicy::review (permission and governorate). */
class ReviewExternalCaseRequest extends ExternalCaseRequest
{
    protected function ability(): string
    {
        return 'review';
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['approved', 'declined'])],
            'note' => ['nullable', 'string', 'max:500', Rule::requiredIf(fn (): bool => $this->input('decision') === 'declined')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'decision.required' => __('external_cases.decision.invalid'),
            'decision.in' => __('external_cases.decision.invalid'),
            'note.required' => __('external_cases.decision.note_required'),
            'note.max' => __('external_cases.decision.note_too_long'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('external_cases.attributes');
    }

    public function decision(): ExternalCaseStatus
    {
        return $this->validated('decision') === 'approved' ? ExternalCaseStatus::GovernorateApproved : ExternalCaseStatus::GovernorateDeclined;
    }

    public function note(): ?string
    {
        $note = $this->validated('note');

        return is_string($note) ? $note : null;
    }
}
