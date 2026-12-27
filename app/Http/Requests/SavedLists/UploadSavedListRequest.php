<?php

namespace App\Http\Requests\SavedLists;

use App\Http\Requests\Concerns\SheetUploadRules;
use App\Services\SheetCheck\SheetCheckOptions;
use App\Services\SheetCheck\SheetProfileColumns;
use Illuminate\Foundation\Http\FormRequest;

/** The upload of a list to be saved: the file and the columns the user chose by hand. */
class UploadSavedListRequest extends FormRequest
{
    use SheetUploadRules;

    protected const HASH_PATTERN = '/^[0-9a-f]{64}$/D';

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...$this->uploadRules($this->roles()),
            'file_sha256' => ['nullable', 'string', 'regex:'.self::HASH_PATTERN],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...$this->uploadMessages(),
            'file_sha256.required' => (string) __('saved_lists.errors.changed'),
            'file_sha256.regex' => (string) __('saved_lists.errors.changed'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('saved_lists.attributes');
    }

    /** The path of the upload where PHP put it; the service reads it there and nothing copies it. */
    public function filePath(): string
    {
        return (string) $this->file('file')?->getRealPath();
    }

    public function fileName(): string
    {
        return (string) $this->file('file')?->getClientOriginalName();
    }

    public function options(): SheetCheckOptions
    {
        $columns = [];

        foreach ($this->roles() as $role) {
            $column = $this->validated("{$role}_column");
            $column === null || $columns[$role] = (int) $column;
        }

        $sheet = $this->validated('sheet');
        $hash = $this->validated('file_sha256');

        return new SheetCheckOptions(
            sheet: $sheet === null ? null : (int) $sheet,
            columns: $columns,
            fileHash: $hash === null ? null : (string) $hash,
        );
    }

    /** @return list<string> */
    private function roles(): array
    {
        return SheetProfileColumns::savedList()->roles();
    }
}
