<?php

use App\Enums\Permission;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    // Only the permission row, so the role matrix lists it on a server that was seeded before. No role is given it:
    // the super admin passes through Gate::before, and an administrator grants it by hand.
    public function up(): void
    {
        PermissionModel::findOrCreate(Permission::CaseStudiesImport->value, 'web');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        PermissionModel::query()->where('name', Permission::CaseStudiesImport->value)->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
