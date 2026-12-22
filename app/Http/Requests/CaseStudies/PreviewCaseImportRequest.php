<?php

namespace App\Http\Requests\CaseStudies;

use App\Enums\CaseImportType;
use App\Enums\Permission;
use App\Http\Requests\Concerns\HasImportCorrections;
use App\Services\Import\CaseStudies\CaseImportColumns;
use App\Services\Import\CaseStudies\CaseImportMode;
use App\Support\BusinessTime;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The check of the import file and the type the user chose for it (and, for disbursed studies, the day they were
 * disbursed on). The sender of each study is a column of the file. Nothing is stored.
 */
class PreviewCaseImportRequest extends FormRequest
{
    use HasImportCorrections;

    private const SHEET_TYPES = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip';

    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null || ! $user->can(Permission::CaseStudiesImport->value)) {
            return false;
        }

        // Writing studies as already disbursed is a disbursement: it needs the permission to confirm one.
        return $this->input('import_type') !== CaseImportType::Disbursed->value || $user->can(Permission::DisbursementsApprove->value);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'extensions:xlsx', 'mimetypes:'.self::SHEET_TYPES, 'max:2048'],
            'import_type' => ['required', Rule::enum(CaseImportType::class)],
            'disbursed_on' => [
                'exclude_unless:import_type,'.CaseImportType::Disbursed->value,
                'required', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:'.BusinessTime::today()->toDateString(),
            ],
            ...$this->correctionRules(),
            ...$this->exclusionRules(),
        ];
    }

    /** @return list<string> */
    protected function correctableKeys(): array
    {
        return CaseImportColumns::TEMPLATE;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'file.required' => (string) __('case_study_import.errors.file_required'),
            'file.extensions' => (string) __('case_study_import.errors.file_type'),
            'file.mimetypes' => (string) __('case_study_import.errors.file_type'),
            'file.max' => (string) __('case_study_import.errors.file_size'),
            'import_type.required' => (string) __('case_study_import.errors.type_required'),
            'import_type.enum' => (string) __('case_study_import.errors.type_required'),
            'disbursed_on.required' => (string) __('case_study_import.errors.date_required'),
            'disbursed_on.date_format' => (string) __('case_study_import.errors.date_invalid'),
            'disbursed_on.after' => (string) __('case_study_import.errors.date_invalid'),
            'disbursed_on.before_or_equal' => (string) __('case_study_import.errors.date_future'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('case_study_import.attributes');
    }

    /** The type and the day the user chose; the day only counts for a file of disbursed studies. */
    public function mode(): CaseImportMode
    {
        $type = CaseImportType::from((string) $this->validated('import_type'));

        return new CaseImportMode($type, $type === CaseImportType::Disbursed ? (string) $this->validated('disbursed_on') : null);
    }

    /** The path of the upload where PHP put it; the service reads it there and nothing copies it. */
    public function filePath(): string
    {
        return (string) $this->file('file')?->getRealPath();
    }
}
