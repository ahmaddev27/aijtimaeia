<?php

namespace App\Repositories\Contracts;

use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;

interface RoleRepository
{
    /**
     * Every role with its permission names and its users count, in 2 queries.
     *
     * @return Collection<int, Role>
     */
    public function allWithPermissions(): Collection;

    /**
     * Row-locked so a concurrent assignment cannot slip in between the check and the change.
     */
    public function findForUpdate(int $id): ?Role;

    public function nameExists(string $name, ?int $exceptId = null): bool;

    public function create(string $name): Role;

    public function rename(Role $role, string $name): void;

    public function delete(Role $role): void;

    public function assignedUsersCount(Role $role): int;

    /**
     * @return list<string>
     */
    public function permissionNames(Role $role): array;

    /**
     * @param  list<string>  $names
     */
    public function grant(Role $role, array $names): void;

    /**
     * @param  list<string>  $names
     */
    public function revoke(Role $role, array $names): void;

    public function flushPermissionCache(): void;
}
