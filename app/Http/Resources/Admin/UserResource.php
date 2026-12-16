<?php

namespace App\Http\Resources\Admin;

use App\Models\User;
use App\Support\RoleLabel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'is_active' => $this->is_active,
            'must_change_password' => $this->must_change_password,
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'roles' => $this->roles->map(fn ($role): array => [
                'name' => $role->name,
                'label' => RoleLabel::for($role->name),
            ])->values(),
        ];
    }
}
