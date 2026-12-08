<?php

namespace App\Http\Requests\Admin\Users;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    /** The policy runs before the rules, so an unauthorised manager gets 403 even on an incomplete body. */
    public function authorize(): bool
    {
        return $this->user()?->can('manage', $this->route('user')) === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'username' => [
                'required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/',
                Rule::unique(User::class, 'username')->ignore($this->route('user')),
            ],
            'governorate_id' => [$this->holdsGovernorateRole() ? 'required' : 'nullable', 'integer', Rule::exists('governorates', 'id')->where('is_active', true)],
        ];
    }

    /** A governorate user without a governorate would see nothing, so it cannot be cleared while they hold the role. */
    private function holdsGovernorateRole(): bool
    {
        $user = $this->route('user');

        return $user instanceof User && RoleName::anyRequiresGovernorate($user->getRoleNames()->all());
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return trans('users.attributes');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'username.unique' => trans('users.validation.username_unique'),
            'username.regex' => trans('users.validation.username_format'),
            'governorate_id.required' => trans('users.validation.governorate_required'),
        ];
    }
}
