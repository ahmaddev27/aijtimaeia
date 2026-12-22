<?php

namespace App\Http\Requests\Governorate;

use App\Http\Requests\Concerns\HasImportCorrections;
use App\Services\Governorate\Cases\GovernorateCaseColumns;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** The check of the governorate's Excel file (#263): only the file. Nothing of it is stored. */
class PreviewGovernorateCaseImportRequest extends FormRequest
{
    use HasImportCorrections;

    private const SHEET_TYPES = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip';

    public function authorize(): bool
    {
        return $this->user()?->can('member_requests.add') === true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return ['file' => ['required', 'file', 'extensions:xlsx', 'mimetypes:'.self::SHEET_TYPES, 'max:2048'], ...$this->correctionRules(), ...$this->exclusionRules()];
    }

    /** @return list<string> */
    protected function correctableKeys(): array
    {
        return GovernorateCaseColumns::KEYS;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'file.required' => (string) __('case_study_import.errors.file_required'),
            'file.extensions' => (string) __('case_study_import.errors.file_type'),
            'file.mimetypes' => (string) __('case_study_import.errors.file_type'),
            'file.max' => (string) __('case_study_import.errors.file_size'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('case_study_import.attributes');
    }

    /** The path of the upload where PHP put it; the service reads it there and nothing copies it. */
    public function filePath(): string
    {
        return (string) $this->file('file')?->getRealPath();
    }
}
