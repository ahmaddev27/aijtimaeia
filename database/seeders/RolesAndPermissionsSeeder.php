<?php

namespace Database\Seeders;

use App\Enums\Permission;
use App\Enums\RoleName;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Safe to re-run: permissions are always ensured, while a template role gets its default
 * permissions only when it does not exist yet, so the admin's later edits are never undone.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        foreach (Permission::cases() as $permission) {
            PermissionModel::findOrCreate($permission->value, 'web');
        }

        foreach (RoleName::templates() as $roleName) {
            $this->createTemplateRole($roleName);
        }

        $registrar->forgetCachedPermissions();
    }

    private function createTemplateRole(RoleName $roleName): void
    {
        $role = Role::query()->firstOrCreate(['name' => $roleName->value, 'guard_name' => 'web']);

        if ($role->wasRecentlyCreated) {
            $role->syncPermissions($roleName->defaultPermissions());
        }
    }
}
