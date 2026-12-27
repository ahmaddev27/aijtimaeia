<?php

namespace App\Http\Requests\SavedLists;

use Illuminate\Foundation\Http\FormRequest;

/** The fields of one row to adopt from the file; none keeps the registry's values. */
class SettleSavedListRowRequest extends FormRequest
{
    private const FIELDS = [
        'name', 'national_id', 'phone_primary', 'phone_secondary', 'governorate', 'sector', 'region', 'org_task', 'gender',
    ];

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'apply' => ['present', 'array', 'max:'.count(self::FIELDS)],
            'apply.*' => ['string', 'distinct', 'in:'.implode(',', self::FIELDS)],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('saved_lists.attributes');
    }

    /** @return list<string> */
    public function fields(): array
    {
        return array_values(array_map(strval(...), (array) $this->validated('apply')));
    }
}
