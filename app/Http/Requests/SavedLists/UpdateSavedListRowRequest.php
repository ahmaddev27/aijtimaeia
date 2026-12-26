<?php

namespace App\Http\Requests\SavedLists;

use App\Support\BusinessTime;
use Illuminate\Foundation\Http\FormRequest;

/** The date of a row, the one value of the file that can be corrected. */
class UpdateSavedListRowRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'event_date' => [
                'present', 'nullable', 'date_format:Y-m-d', 'after_or_equal:1948-01-01',
                'before_or_equal:'.BusinessTime::today()->toDateString(),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['event_date.date_format' => (string) __('saved_lists.errors.event_date_format')];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('saved_lists.attributes');
    }

    public function eventDate(): ?string
    {
        return $this->validated('event_date');
    }
}
