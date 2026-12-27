<?php

namespace App\Http\Requests\Concerns;

use App\Services\SheetCheck\SheetFile;

/** The upload of a worksheet and the columns the user set by hand. */
trait SheetUploadRules
{
    private const SHEET_TYPES = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip';

    /**
     * @param  list<string>  $roles  the columns that may be set by hand, as `<role>_column`
     * @return array<string, array<int, mixed>>
     */
    protected function uploadRules(array $roles): array
    {
        $columns = [];

        foreach ($roles as $role) {
            $columns["{$role}_column"] = ['nullable', 'integer', 'between:-1,39'];
        }

        return [
            'file' => ['required', 'file', 'extensions:xlsx', 'mimetypes:'.self::SHEET_TYPES, 'max:'.SheetFile::MAX_KILOBYTES],
            'sheet' => ['nullable', 'integer', 'between:0,49'],
            ...$columns,
        ];
    }

    /** @return array<string, string> */
    protected function uploadMessages(): array
    {
        return [
            'file.required' => (string) __('sheet_check.errors.file_required'),
            'file.extensions' => (string) __('sheet_check.errors.file_type'),
            'file.mimetypes' => (string) __('sheet_check.errors.file_type'),
            'file.max' => (string) __('sheet_check.errors.file_size'),
        ];
    }
}
