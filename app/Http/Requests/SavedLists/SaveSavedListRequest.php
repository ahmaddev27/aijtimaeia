<?php

namespace App\Http\Requests\SavedLists;

/** The same upload again, with the name of the list and the token of the answer the user saw. */
class SaveSavedListRequest extends UploadSavedListRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'name' => ['required', 'string', 'max:150'],
            'file_sha256' => ['required', 'string', 'regex:'.self::HASH_PATTERN],
            'token' => ['required', 'string', 'regex:'.self::HASH_PATTERN],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'name.required' => (string) __('saved_lists.errors.name_invalid'),
            'token.required' => (string) __('saved_lists.errors.stale'),
            'token.regex' => (string) __('saved_lists.errors.stale'),
        ];
    }

    public function listName(): string
    {
        return (string) $this->validated('name');
    }

    public function token(): string
    {
        return (string) $this->validated('token');
    }
}
