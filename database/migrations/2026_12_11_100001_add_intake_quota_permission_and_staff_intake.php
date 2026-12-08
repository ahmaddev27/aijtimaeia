<?php

use App\Enums\RoleName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const QUOTA = 'intake_tickets.set_quota';

    private const MANAGE = 'intake_tickets.manage';

    private const TOGGLE = 'member_requests.toggle_intake';

    // Additive only. Everyone who could set a quota through the manage permission keeps doing so, so nobody loses
    // anything; the governorate staff role gets the tickets and the switch of its own governorate, never the quota.
    public function up(): void
    {
        DB::transaction(function (): void {
            $quota = PermissionModel::findOrCreate(self::QUOTA, 'web');
            $manage = PermissionModel::findOrCreate(self::MANAGE, 'web');
            $toggle = PermissionModel::findOrCreate(self::TOGGLE, 'web');

            // The staff role is left out even if someone hand-granted it manage: the quota is the administrator's alone.
            Role::query()->with('permissions')->where('name', '!=', RoleName::GovernorateStaff->value)
                ->whereHas('permissions', fn ($query) => $query->whereKey($manage->getKey()))
                ->get()->each(fn (Role $role) => $role->givePermissionTo($quota));

            Role::query()->with('permissions')->where('name', RoleName::GovernorateStaff->value)->where('guard_name', 'web')
                ->get()->each(fn (Role $role) => $role->givePermissionTo([$manage, $toggle]));
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // The staff role loses manage and toggle_intake even if they were hand-granted before this step; other roles keep
    // manage, and the quota permission goes with its row.
    public function down(): void
    {
        Role::query()->with('permissions')->where('name', RoleName::GovernorateStaff->value)->where('guard_name', 'web')
            ->get()->each(fn (Role $role) => $role->revokePermissionTo([self::MANAGE, self::TOGGLE]));

        PermissionModel::query()->where('name', self::QUOTA)->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
