<?php

namespace App\Http\Requests\Admin\Roles;

use Illuminate\Contracts\Validation\ValidationRule;

class RenameRoleRequest extends StoreRoleRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'min:2', 'max:60', $this->uniqueName((int) $this->route('role'))]];
    }
}
