<?php

namespace App\Repositories\Contracts;

use App\Enums\RoleName;
use App\Models\User;

interface UserRepository
{
    public function findByUsername(string $username): ?User;

    public function usernameExists(string $username): bool;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): User;

    public function assignRole(User $user, RoleName $role): void;

    public function removeRole(User $user, RoleName $role): void;

    /**
     * Ids of the active, non-deleted users holding the role, row-locked so two concurrent
     * demotions cannot both see "another one is left".
     *
     * @return list<int>
     */
    public function lockActiveIdsWithRole(RoleName $role): array;
}
