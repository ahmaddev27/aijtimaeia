<?php

namespace App\Http\Requests\SavedLists;

use Illuminate\Foundation\Http\FormRequest;

class SearchSavedListRowRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['q' => ['required', 'string', 'max:100']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('saved_lists.attributes');
    }

    public function term(): string
    {
        return (string) $this->validated('q');
    }
}
