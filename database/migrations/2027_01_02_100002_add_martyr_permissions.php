<?php

use App\Enums\RoleName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Data only, additive. The martyr records are the system manager's alone until an administrator grants them. */
return new class extends Migration
{
    private const PERMISSIONS = ['martyrs.view', 'martyrs.manage', 'martyrs.export'];

    public function up(): void
    {
        DB::transaction(function (): void {
            $permissions = array_map(fn (string $name) => PermissionModel::findOrCreate($name, 'web'), self::PERMISSIONS);

            Role::query()->where('name', RoleName::SystemManager->value)->where('guard_name', 'web')
                ->get()->each(fn (Role $role) => $role->givePermissionTo($permissions));
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // Deleting a permission row removes it from every role that holds it.
    public function down(): void
    {
        PermissionModel::query()->whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
