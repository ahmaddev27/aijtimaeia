<?php

namespace App\Http\Requests\Persons;

use App\Enums\Permission;

class UpdatePersonRequest extends PersonWriteRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::PersonsUpdate->value) ?? false;
    }

    /**
     * Only the fields that were sent are validated and changed.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $rules = array_map(fn (array $rule): array => ['sometimes', ...$rule], $this->fieldRules());
        $rules['full_name'] = ['sometimes', 'required', ...$this->fieldRules()['full_name']];

        return $rules;
    }
}
