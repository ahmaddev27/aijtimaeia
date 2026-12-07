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
     * Secrets never leave the server: only whether two-factor is set up is exposed.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'governorate_id' => $this->governorate_id,
            'is_active' => $this->is_active,
            'two_factor_exempt' => $this->two_factor_exempt,
            'two_factor_enabled' => $this->two_factor_confirmed_at !== null,
            'must_change_password' => $this->must_change_password,
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'roles' => $this->roles->map(fn ($role): array => [
                'name' => $role->name,
                'label' => RoleLabel::for($role->name),
            ])->values(),
        ];
    }
}
