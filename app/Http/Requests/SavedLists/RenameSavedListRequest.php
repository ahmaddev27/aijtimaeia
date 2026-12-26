<?php

namespace App\Http\Requests\SavedLists;

use Illuminate\Foundation\Http\FormRequest;

class RenameSavedListRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:150']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['name.required' => (string) __('saved_lists.errors.name_invalid')];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('saved_lists.attributes');
    }

    public function listName(): string
    {
        return (string) $this->validated('name');
    }
}
