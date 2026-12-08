<?php

namespace App\Http\Requests\CaseStudies;

use App\Enums\Permission;
use App\Services\CaseStudies\CaseStudyFieldRules;
use Illuminate\Foundation\Http\FormRequest;

/** The check of the import file: the file itself and the sender chosen once for all its rows. Nothing is stored. */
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
            ...CaseStudyFieldRules::senderRules(),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...CaseStudyFieldRules::senderMessages(),
            'file.required' => (string) __('case_study_import.errors.file_required'),
            'file.extensions' => (string) __('case_study_import.errors.file_type'),
            'file.mimetypes' => (string) __('case_study_import.errors.file_type'),
            'file.max' => (string) __('case_study_import.errors.file_size'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [...CaseStudyFieldRules::attributes(), ...(array) __('case_study_import.attributes')];
    }

    /** The path of the upload where PHP put it; the service reads it there and nothing copies it. */
    public function filePath(): string
    {
        return (string) $this->file('file')?->getRealPath();
    }

    /** @return array<string, mixed> sender_type, sender_committee_id and sender_name as validated */
    public function sender(): array
    {
        return array_intersect_key($this->validated(), array_flip(['sender_type', 'sender_committee_id', 'sender_name']));
    }
}
