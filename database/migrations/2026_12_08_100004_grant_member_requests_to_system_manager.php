<?php

use App\Enums\RoleName;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Contracts\Permission as PermissionContract;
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
        $permissions = array_map(
            fn (string $name): PermissionContract => PermissionModel::findOrCreate($name, 'web'),
            self::names(),
        );

        // No role yet (a fresh install): the seeder creates it with the whole catalog.
        $role?->givePermissionTo($permissions);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        PermissionModel::query()->whereIn('name', self::names())->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // Listed by name, not read from the enum: a later permission in the group must not be granted or removed here.
    /** @return list<string> */
    private static function names(): array
    {
        return [
            'member_requests.view', 'member_requests.all_governorates', 'member_requests.review',
            'member_requests.toggle_intake', 'intake_tickets.manage',
        ];
    }
};
