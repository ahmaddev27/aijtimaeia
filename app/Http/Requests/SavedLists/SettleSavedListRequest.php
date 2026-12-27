<?php

namespace App\Http\Requests\SavedLists;

use Illuminate\Foundation\Http\FormRequest;

/** What to do with every difference of a list at once. */
class SettleSavedListRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['mode' => ['required', 'in:fill,keep']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('saved_lists.attributes');
    }

    public function fillsGaps(): bool
    {
        return $this->validated('mode') === 'fill';
    }
}
