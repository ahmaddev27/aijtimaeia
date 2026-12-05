<?php

use App\Enums\Permission;
use App\Enums\RoleName;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    // The seeder gives a template role its permissions only when it is created, so a server that already has the
    // system manager role needs this grant once. Only that role gets it; the super admin passes through Gate::before.
    public function up(): void
    {
        $role = Role::query()->where('name', RoleName::SystemManager->value)->where('guard_name', 'web')->first();

        // No role yet (a fresh install): the seeder creates it with the whole catalog.
        $role?->givePermissionTo(PermissionModel::findOrCreate(Permission::DataExportFull->value, 'web'));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        PermissionModel::query()->where('name', Permission::DataExportFull->value)->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
