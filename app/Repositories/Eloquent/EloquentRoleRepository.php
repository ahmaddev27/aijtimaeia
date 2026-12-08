<?php

namespace App\Repositories\Eloquent;

use App\Enums\RoleName;
use App\Repositories\Contracts\RoleRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class EloquentRoleRepository implements RoleRepository
{
    private const GUARD = 'web';

    public function allWithPermissions(): Collection
    {
        return Role::query()
            ->select(['id', 'name'])
            ->where('guard_name', self::GUARD)
            ->whereNotIn('name', RoleName::portalRoleNames())
            ->withCount('users')
            ->with('permissions:id,name')
            ->orderBy('id')
            ->get();
    }

    public function findForUpdate(int $id): ?Role
    {
        return Role::query()
            ->select(['id', 'name', 'guard_name'])
            ->where('guard_name', self::GUARD)
            ->whereNotIn('name', RoleName::portalRoleNames())
            ->lockForUpdate()
            ->find($id);
    }

    public function nameExists(string $name, ?int $exceptId = null): bool
    {
        return Role::query()
            ->where('guard_name', self::GUARD)
            ->where('name', $name)
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();
    }

    public function create(string $name): Role
    {
        return Role::query()->create(['name' => $name, 'guard_name' => self::GUARD]);
    }

    public function rename(Role $role, string $name): void
    {
        $role->forceFill(['name' => $name])->save();
    }

    public function delete(Role $role): void
    {
        $role->delete();
    }

    public function assignedUsersCount(Role $role): int
    {
        return DB::table(config('permission.table_names.model_has_roles'))
            ->where('role_id', $role->getKey())
            ->count();
    }

    public function permissionNames(Role $role): array
    {
        return $role->permissions()->pluck('name')->all();
    }

    public function grant(Role $role, array $names): void
    {
        foreach ($names as $name) {
            Permission::findOrCreate($name, self::GUARD);
        }

        $role->givePermissionTo($names);
    }

    public function revoke(Role $role, array $names): void
    {
        $role->revokePermissionTo($names);
    }

    public function flushPermissionCache(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
