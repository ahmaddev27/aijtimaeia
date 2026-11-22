<?php

namespace App\Http\Requests\Admin\Users;

use App\Enums\RoleName;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTwoFactorExemptionRequest extends FormRequest
{
    /** Only the super admin decides who skips two-factor authentication (FR-AUTH-03). */
    public function authorize(): bool
    {
        return $this->user()?->hasRole(RoleName::SuperAdmin->value) === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['exempt' => ['required', 'boolean']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return trans('users.attributes');
    }
}
