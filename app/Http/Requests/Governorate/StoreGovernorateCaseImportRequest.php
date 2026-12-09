<?php

namespace App\Http\Requests\Governorate;

use App\Enums\ImportChoice;
use App\Services\Import\CaseStudies\CaseImportColumns;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/** The import: the same file as the check, plus the SHA-256 the check returned. */
class StoreGovernorateCaseImportRequest extends PreviewGovernorateCaseImportRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'file_sha256' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/'],
            // Row number => choice, only for the rows the check showed as different; the server decides which rows those are.
            'choices' => ['nullable', 'array', 'max:'.CaseImportColumns::MAX_ROWS],
            'choices.*' => ['string', Rule::enum(ImportChoice::class)],
        ];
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

    /** @return array<int|string, mixed> Excel row number => choice */
    public function choices(): array
    {
        return (array) $this->validated('choices', []);
    }
}
