<?php

namespace App\Http\Requests\Persons;

use App\Enums\Permission;

class StorePersonRequest extends PersonWriteRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::PersonsCreate->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $rules = $this->fieldRules();
        $rules['full_name'] = ['required', ...$rules['full_name']];

        return $rules;
    }
}
