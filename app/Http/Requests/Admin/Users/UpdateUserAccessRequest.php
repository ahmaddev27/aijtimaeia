<?php

namespace App\Http\Requests\Admin\Users;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserAccessRequest extends FormRequest
{
    /** The policy runs before the rules, so an unauthorised manager gets 403 even on an incomplete body. */
    public function authorize(): bool
    {
        return $this->user()?->can('manage', $this->route('user')) === true;
    }

    /**
     * Access comes from roles only (product owner, 2026-11-26); a stray `permissions` key is never validated nor read.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'roles' => ['present', 'array'],
            'roles.*' => ['string', 'distinct', Rule::exists('roles', 'name')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'roles.*.exists' => trans('users.validation.role_unknown'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return trans('users.attributes');
    }
}
