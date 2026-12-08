<?php

namespace App\Http\Requests\Governorate;

use App\Services\Governorate\GovernorateLetterService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** The requests chosen for a letter and an optional note; whether each is still available is the service's, under a lock. */
class StoreGovernorateLetterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('member_requests.send_letter') === true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'request_ids' => ['required', 'array', 'min:1', 'max:'.GovernorateLetterService::MAX_REQUESTS],
            'request_ids.*' => ['integer', 'min:1', 'distinct'],
            'note' => ['nullable', 'string', 'max:'.GovernorateLetterService::MAX_NOTE],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('governorate_letters.attributes');
    }

    /** @return list<int> */
    public function requestIds(): array
    {
        return array_map('intval', (array) $this->validated('request_ids'));
    }

    public function note(): ?string
    {
        return $this->validated('note');
    }
}
