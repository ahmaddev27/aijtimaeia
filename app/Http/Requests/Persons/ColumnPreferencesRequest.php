<?php

namespace App\Http\Requests\Persons;

use App\Enums\Permission;
use App\Services\Search\PersonColumns;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ColumnPreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::PersonsView->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'columns' => ['required', 'array', 'min:1', 'max:'.count(PersonColumns::LABELS)],
            'columns.*' => ['required', 'string', 'distinct', Rule::in(PersonColumns::allowed())],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['columns' => 'الأعمدة', 'columns.*' => 'العمود'];
    }

    /** @return list<string> */
    public function columns(): array
    {
        return array_values($this->validated('columns'));
    }
}
