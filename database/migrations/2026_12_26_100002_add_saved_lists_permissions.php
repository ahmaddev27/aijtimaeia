<?php

use App\Enums\RoleName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Data only, additive: the system manager may see and manage the saved lists. No other role is touched. */
return new class extends Migration
{
    private const VIEW = 'saved_lists.view';

    private const MANAGE = 'saved_lists.manage';

    public function up(): void
    {
        DB::transaction(function (): void {
            $view = PermissionModel::findOrCreate(self::VIEW, 'web');
            $manage = PermissionModel::findOrCreate(self::MANAGE, 'web');

            Role::query()->where('name', RoleName::SystemManager->value)->where('guard_name', 'web')
                ->get()->each(fn (Role $role) => $role->givePermissionTo([$view, $manage]));
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // Deleting a permission row removes it from every role that holds it.
    public function down(): void
    {
        PermissionModel::query()->whereIn('name', [self::VIEW, self::MANAGE])->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
