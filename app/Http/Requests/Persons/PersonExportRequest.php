<?php

namespace App\Http\Requests\Persons;

use App\Enums\Permission;
use Illuminate\Contracts\Validation\Validator;

/** The search page's own criteria (so the file matches the screen), for a user who may export. */
class PersonExportRequest extends PersonSearchRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::PersonsExport->value) ?? false;
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            ...parent::after(),
            function (Validator $validator): void {
                if ($validator->errors()->isEmpty() && $this->criteria()->isEmpty()) {
                    $validator->errors()->add('q', __('export.errors.nothing_to_export'));
                }
            },
        ];
    }
}
