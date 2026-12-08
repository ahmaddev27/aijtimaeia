<?php

namespace App\Http\Requests\Governorate;

use App\Services\Governorate\MemberRequestReviewService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** The reason of a rejection is required; the governorate boundary is the service's. */
class RejectMemberRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('member_requests.review') === true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:3', 'max:'.MemberRequestReviewService::MAX_REASON]];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('governorate_letters.attributes');
    }

    public function reason(): string
    {
        return (string) $this->validated('reason');
    }
}
