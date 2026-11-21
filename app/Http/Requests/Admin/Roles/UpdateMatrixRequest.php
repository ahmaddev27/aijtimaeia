<?php

namespace App\Http\Requests\Admin\Roles;

use App\Enums\Permission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMatrixRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['present', 'array'],
            'permissions.*.*' => ['string', Rule::in(Permission::values())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['permissions.*.*.in' => __('roles.messages.permission_unknown')];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return __('roles.attributes');
    }

    /**
     * @return array<int|string, list<string>>
     */
    public function desiredByRole(): array
    {
        return array_map(
            fn (array $names): array => array_values(array_unique($names)),
            $this->validated('permissions'),
        );
    }
}
