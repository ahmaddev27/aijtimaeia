<?php

namespace App\Http\Requests\SavedLists;

use Illuminate\Foundation\Http\FormRequest;

class AddSavedListPersonRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'with_id' => ['required', 'boolean'],
            'confirmed' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('saved_lists.attributes');
    }

    public function withId(): bool
    {
        return $this->boolean('with_id');
    }

    public function confirmed(): bool
    {
        return $this->boolean('confirmed');
    }
}
