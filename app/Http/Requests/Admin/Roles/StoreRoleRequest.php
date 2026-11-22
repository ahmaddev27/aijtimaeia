<?php

namespace App\Http\Requests\Admin\Roles;

use App\Services\RoleService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreRoleRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'min:2', 'max:60', $this->uniqueName(null)]];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return __('roles.attributes');
    }

    protected function uniqueName(?int $exceptId): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($exceptId): void {
            if (app(RoleService::class)->nameTaken((string) $value, $exceptId)) {
                $fail(__('roles.messages.name_unique'));
            }
        };
    }
}
