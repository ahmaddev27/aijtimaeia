<?php

namespace App\Http\Requests\Governorate;

use Illuminate\Contracts\Validation\ValidationRule;

/** The import: the same file as the check, plus the SHA-256 the check returned. */
class StoreGovernorateCaseImportRequest extends PreviewGovernorateCaseImportRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [...parent::rules(), 'file_sha256' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'file_sha256.required' => (string) __('case_study_import.errors.hash_invalid'),
            'file_sha256.regex' => (string) __('case_study_import.errors.hash_invalid'),
        ];
    }

    public function fileHash(): string
    {
        return (string) $this->validated('file_sha256');
    }
}
