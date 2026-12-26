<?php

namespace App\Http\Requests\SheetCheck;

use App\Services\SheetCheck\SheetCheckOptions;
use App\Services\SheetCheck\SheetColumns;
use App\Services\SheetCheck\SheetFile;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The upload of the sheet check and what the user set by hand, for the check and for the download of its result.
 * The download repeats the check, so it must name the file that was looked at. Nothing is stored.
 */
class CheckSheetRequest extends FormRequest
{
    private const SHEET_TYPES = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip';

    /** Room for one choice on each of the rows a sheet may hold. */
    private const MAX_CHOICES_LENGTH = 600000;

    private const REF_PATTERN = '/^(?:[pe]:\d{1,18}|'.SheetCheckOptions::NOBODY.')$/D';

    private const TOKEN_PATTERN = '/^[0-9a-f]{16}$/D';

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $columns = [];

        foreach (SheetColumns::ROLES as $role) {
            $columns["{$role}_column"] = ['nullable', 'integer', 'between:-1,39'];
        }

        return [
            'file' => ['required', 'file', 'extensions:xlsx', 'mimetypes:'.self::SHEET_TYPES, 'max:'.SheetFile::MAX_KILOBYTES],
            'sheet' => ['nullable', 'integer', 'between:0,49'],
            ...$columns,
            'choices' => ['bail', 'nullable', 'string', 'max:'.self::MAX_CHOICES_LENGTH, $this->choicesRule()],
            'file_sha256' => [
                $this->routeIs('sheet-check.export') ? 'required' : 'required_with:choices',
                'nullable', 'string', 'regex:/^[0-9a-f]{64}$/D',
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'file.required' => (string) __('sheet_check.errors.file_required'),
            'file.extensions' => (string) __('sheet_check.errors.file_type'),
            'file.mimetypes' => (string) __('sheet_check.errors.file_type'),
            'file.max' => (string) __('sheet_check.errors.file_size'),
            'file_sha256.required' => (string) __('sheet_check.errors.changed'),
            'file_sha256.required_with' => (string) __('sheet_check.errors.changed'),
            'file_sha256.regex' => (string) __('sheet_check.errors.changed'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('sheet_check.attributes');
    }

    /** The path of the upload where PHP put it; the service reads it there and nothing copies it. */
    public function filePath(): string
    {
        return (string) $this->file('file')?->getRealPath();
    }

    public function options(): SheetCheckOptions
    {
        $columns = [];

        foreach (SheetColumns::ROLES as $role) {
            $column = $this->validated("{$role}_column");
            $column === null || $columns[$role] = (int) $column;
        }

        $sheet = $this->validated('sheet');
        $hash = $this->validated('file_sha256');

        return new SheetCheckOptions(
            sheet: $sheet === null ? null : (int) $sheet,
            columns: $columns,
            choices: self::decodeChoices((string) $this->validated('choices')) ?? [],
            fileHash: $hash === null ? null : (string) $hash,
        );
    }

    private function choicesRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (self::decodeChoices((string) $value) === null) {
                $fail((string) __('sheet_check.errors.choices'));
            }
        };
    }

    /**
     * @return array<int, array{ref: string, token: string}>|null null when the text is not a list of choices
     */
    private static function decodeChoices(string $json): ?array
    {
        if ($json === '') {
            return [];
        }

        $decoded = json_decode($json, true, 3);

        if (! is_array($decoded) || count($decoded) > SheetFile::MAX_PEOPLE) {
            return null;
        }

        $choices = [];

        foreach ($decoded as $row => $choice) {
            if (! is_int($row) || $row < 1 || ! self::isChoice($choice)) {
                return null;
            }

            $choices[$row] = ['ref' => $choice['ref'], 'token' => $choice['token']];
        }

        return $choices;
    }

    /** @phpstan-assert-if-true array{ref: string, token: string} $choice */
    private static function isChoice(mixed $choice): bool
    {
        return is_array($choice)
            && is_string($choice['ref'] ?? null) && preg_match(self::REF_PATTERN, $choice['ref']) === 1
            && is_string($choice['token'] ?? null) && preg_match(self::TOKEN_PATTERN, $choice['token']) === 1;
    }
}
