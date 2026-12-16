<?php

namespace App\Http\Requests\CaseStudies;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;

/** The check of the import file. The sender of each study is a column of the file, so the file is all there is. Nothing is stored. */
class PreviewCaseImportRequest extends FormRequest
{
    private const SHEET_TYPES = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip';

    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CaseStudiesImport->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'extensions:xlsx', 'mimetypes:'.self::SHEET_TYPES, 'max:2048'],
        ];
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
