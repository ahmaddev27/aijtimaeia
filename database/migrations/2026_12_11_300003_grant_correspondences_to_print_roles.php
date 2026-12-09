<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    // The seeder gives a template role its permissions only when it is created, so every role that already holds
    // `case_studies.print` gets the two correspondence permissions here, once.
    public function up(): void
    {
        foreach (self::names() as $name) {
            PermissionModel::findOrCreate($name, 'web');
        }

        Role::query()
            ->where('guard_name', 'web')
            ->whereHas('permissions', fn ($query) => $query->where('name', 'case_studies.print'))
            // givePermissionTo() reads the role's current permissions; loading them up front avoids a lazy load per role.
            ->with('permissions')
            ->get()
            ->each(fn (Role $role) => $role->givePermissionTo(self::names()));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        PermissionModel::query()->whereIn('name', self::names())->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @return list<string> */
    private static function names(): array
    {
        return ['correspondences.view', 'correspondences.create'];
    }
};
