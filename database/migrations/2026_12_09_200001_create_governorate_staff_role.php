<?php

use App\Enums\RoleName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Contracts\Permission as PermissionContract;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    // The seeder runs only on a fresh install, so a server that already has data gets the ready role from here.
    // A role that exists is left exactly as it is: the super admin may have edited its permissions.
    public function up(): void
    {
        // One transaction: a failure leaves no half-made role, so a later run still creates it; a role that exists is never touched.
        DB::transaction(function (): void {
            $role = Role::query()->firstOrCreate(['name' => RoleName::GovernorateStaff->value, 'guard_name' => 'web']);

            if ($role->wasRecentlyCreated) {
                $role->syncPermissions(array_map(
                    fn (string $name): PermissionContract => PermissionModel::findOrCreate($name, 'web'),
                    self::names(),
                ));
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // A role someone already holds stays: removing it would silently take their access away.
    public function down(): void
    {
        $role = Role::query()->where('name', RoleName::GovernorateStaff->value)->where('guard_name', 'web')->first();

        if ($role !== null && $role->users()->doesntExist()) {
            $role->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // Listed by name, not read from the enum: a later change to the default set must not alter this historical step.
    /** @return list<string> */
    private static function names(): array
    {
        return [
            'external_cases.view', 'external_cases.create', 'external_cases.update', 'external_cases.review',
            'external_cases.batch', 'external_cases.print', 'external_cases.export',
            'member_requests.view', 'member_requests.review',
        ];
    }
};
