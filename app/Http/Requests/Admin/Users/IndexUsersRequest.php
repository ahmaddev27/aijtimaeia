<?php

namespace App\Http\Requests\Admin\Users;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexUsersRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'string', Rule::exists('roles', 'name')],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'governorate_id' => ['nullable', 'integer', Rule::exists('governorates', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return trans('users.attributes');
    }

    /**
     * @return array{search?: ?string, role?: ?string, status?: ?string, governorate_id?: int|string|null}
     */
    public function filters(): array
    {
        return $this->safe()->only(['search', 'role', 'status', 'governorate_id']);
    }
}
