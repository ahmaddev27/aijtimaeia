<?php

namespace App\Http\Requests\Governorate;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** The national id typed on the add-case form (#263); whether it may be added is the service's, in the account's governorate. */
class LookupGovernorateCaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('member_requests.add') === true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return ['national_id' => ['required', 'string', 'max:30']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('governorate_cases.attributes');
    }

    public function nationalId(): string
    {
        return (string) $this->validated('national_id');
    }
}
