<?php

namespace App\Repositories\Eloquent;

use App\Enums\RoleName;
use App\Models\User;
use App\Repositories\Contracts\UserRepository;
use Spatie\Permission\Models\Role;

class EloquentUserRepository implements UserRepository
{
    public function findByUsername(string $username): ?User
    {
        return User::query()->where('username', $username)->first();
    }

    public function usernameExists(string $username): bool
    {
        return User::withTrashed()->where('username', $username)->exists();
    }

    public function create(array $attributes): User
    {
        return User::query()->create($attributes);
    }

    public function assignRole(User $user, RoleName $role): void
    {
        Role::findOrCreate($role->value, 'web');
        $user->assignRole($role->value);
    }

    public function removeRole(User $user, RoleName $role): void
    {
        $user->removeRole($role->value);
    }

    public function lockActiveIdsWithRole(RoleName $role): array
    {
        return User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn ($roles) => $roles->where('name', $role->value))
            ->lockForUpdate()
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }
}
