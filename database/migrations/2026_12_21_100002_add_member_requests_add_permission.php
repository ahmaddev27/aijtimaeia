<?php

use App\Enums\RoleName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Data only (#263), additive. The governorate role may add cases itself; the system manager holds it too, because it
 * must hold every permission a governorate account holds (the subset rule). No other role is touched.
 */
return new class extends Migration
{
    private const ADD = 'member_requests.add';

    public function up(): void
    {
        DB::transaction(function (): void {
            $add = PermissionModel::findOrCreate(self::ADD, 'web');

            foreach ([RoleName::GovernorateStaff, RoleName::SystemManager] as $name) {
                Role::query()->where('name', $name->value)->where('guard_name', 'web')
                    ->get()->each(fn (Role $role) => $role->givePermissionTo($add));
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // Deleting a permission row removes it from every role that holds it.
    public function down(): void
    {
        PermissionModel::query()->where('name', self::ADD)->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
