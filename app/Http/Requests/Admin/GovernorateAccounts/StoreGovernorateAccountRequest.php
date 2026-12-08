<?php

namespace App\Http\Requests\Admin\GovernorateAccounts;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGovernorateAccountRequest extends FormRequest
{
    /** The policy runs before the rules, so an unauthorised manager gets 403 even on an incomplete body. */
    public function authorize(): bool
    {
        return $this->user()?->can('createGovernorateAccount', User::class) === true;
    }

    /**
     * Whether the governorate is open and still free is the service's decision, under the same rules as the database key.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'username' => [
                'required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/',
                Rule::unique(User::class, 'username'),
            ],
            'governorate_id' => ['required', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return trans('users.attributes') + ['governorate_id' => 'المحافظة'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'username.unique' => trans('users.validation.username_unique'),
            'username.regex' => trans('users.validation.username_format'),
        ];
    }
}
