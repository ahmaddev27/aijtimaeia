<?php

namespace App\Http\Requests\Admin\Users;

use App\Services\UserService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
     * The server-side twin of the disabled checkboxes: a role holding a permission the actor lacks is refused.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(UserService $users): array
    {
        return [function (Validator $validator) use ($users): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($users->lacksRequiredGovernorate($this->route('user'), $this->validated('roles'))) {
                $validator->errors()->add('roles', trans('users.validation.governorate_required'));
            }

            if ($users->ungrantableRoles($this->user(), $this->validated('roles')) !== []) {
                $validator->errors()->add('roles', trans('users.access_exceeds_own'));
            }
        }];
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
