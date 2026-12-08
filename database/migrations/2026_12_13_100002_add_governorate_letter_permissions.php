<?php

use App\Enums\RoleName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Data only (#255), additive. The governorate role may send letters; the system manager may read and print the letters
 * received and holds every permission a governorate account holds (the subset rule, so it can still manage the accounts). No other role is touched.
 */
return new class extends Migration
{
    private const SEND = 'member_requests.send_letter';

    private const VIEW = 'governorate_letters.view';

    private const PRINT = 'governorate_letters.print';

    public function up(): void
    {
        DB::transaction(function (): void {
            $send = PermissionModel::findOrCreate(self::SEND, 'web');
            $view = PermissionModel::findOrCreate(self::VIEW, 'web');
            $print = PermissionModel::findOrCreate(self::PRINT, 'web');

            Role::query()->where('name', RoleName::GovernorateStaff->value)->where('guard_name', 'web')
                ->get()->each(fn (Role $role) => $role->givePermissionTo($send));
            Role::query()->where('name', RoleName::SystemManager->value)->where('guard_name', 'web')
                ->get()->each(fn (Role $role) => $role->givePermissionTo([$send, $view, $print]));
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // Deleting a permission row removes it from every role that holds it.
    public function down(): void
    {
        PermissionModel::query()->whereIn('name', [self::SEND, self::VIEW, self::PRINT])->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
