<?php

namespace App\Http\Requests\ExternalCases;

use App\Models\ExternalCase;
use Illuminate\Foundation\Http\FormRequest;

/** The national id travels in the body, never in the URL, so it stays out of access logs. */
class LookupExternalPersonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ExternalCase::class) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['national_id' => ['required', 'string', 'max:40']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['national_id' => (string) __('external_cases.attributes.national_id')];
    }
}
