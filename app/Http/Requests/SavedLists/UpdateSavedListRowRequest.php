<?php

namespace App\Http\Requests\SavedLists;

use App\Services\SavedLists\SavedListPlan;
use App\Support\BusinessTime;
use Illuminate\Foundation\Http\FormRequest;

/** What the file wrote on one row, as the user corrected it. The form sends every value. */
class UpdateSavedListRowRequest extends FormRequest
{
    private const TEXTS = [
        'name', 'national_id_text', 'phone_text', 'phone_secondary_text', 'governorate_text', 'sector_text',
        'region_text', 'task_text', 'gender_text',
    ];

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $texts = [];
        foreach (self::TEXTS as $field) {
            $texts[$field] = ['present', 'nullable', 'string', 'max:'.SavedListPlan::LENGTHS[$field]];
        }

        return [
            ...$texts,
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
        return [...(array) __('saved_lists.attributes'), 'name' => (string) __('saved_lists.fields.name')];
    }

    /** @return array<string, string|null> */
    public function values(): array
    {
        return array_map(fn (mixed $value): ?string => $value === null ? null : (string) $value, $this->validated());
    }
}
