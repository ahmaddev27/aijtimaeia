<?php

use App\Enums\Permission;
use App\Enums\PermissionGroup;
use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

const GOVERNORATE_STAFF_PERMISSIONS = [
    'external_cases.batch', 'external_cases.create', 'external_cases.export', 'external_cases.print',
    'external_cases.review', 'external_cases.update', 'external_cases.view',
    'member_requests.review', 'member_requests.view',
];

// What the role holds today: the permissions its own migration gave plus the tickets and the switch (issue #245).
const GOVERNORATE_STAFF_DEFAULTS = [
    'external_cases.batch', 'external_cases.create', 'external_cases.export', 'external_cases.print',
    'external_cases.review', 'external_cases.update', 'external_cases.view',
    'intake_tickets.manage', 'member_requests.review', 'member_requests.toggle_intake', 'member_requests.view',
];

function governorateStaffMigration(): object
{
    return require database_path('migrations/2026_12_09_200001_create_governorate_staff_role.php');
}

/** RefreshDatabase already ran the migration, so the role is removed first to make up() do real work. */
function withoutGovernorateStaffRole(): void
{
    Role::query()->where('name', RoleName::GovernorateStaff->value)->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
}

function governorateStaffPermissions(): array
{
    return Role::findByName(RoleName::GovernorateStaff->value, 'web')->permissions()->orderBy('name')->pluck('name')->all();
}

it('has the Arabic label and is one of the templates', function () {
    expect(RoleName::GovernorateStaff->value)->toBe('governorate_staff')
        ->and(RoleName::GovernorateStaff->label())->toBe('موظف محافظة')
        ->and(RoleName::templates())->toContain(RoleName::GovernorateStaff);
});

it('defaults to exactly the own-governorate permissions', function () {
    $defaults = RoleName::GovernorateStaff->defaultPermissions();
    sort($defaults);

    expect($defaults)->toBe(GOVERNORATE_STAFF_DEFAULTS);
});

it('never includes a cross-governorate, destructive, admin or registry permission', function () {
    $held = RoleName::GovernorateStaff->defaultPermissions();
    $forbidden = collect(Permission::values())->filter(fn (string $name): bool => str_ends_with($name, '.all_governorates')
        || str_starts_with($name, 'persons.') || str_starts_with($name, 'case_studies.') || str_starts_with($name, 'disbursements.')
        || in_array($name, ['external_cases.delete', 'intake_tickets.set_quota'], true))
        ->merge(array_map(fn (Permission $permission): string => $permission->value, Permission::inGroup(PermissionGroup::Administration)));

    expect(array_intersect($held, $forbidden->all()))->toBe([]);
});

it('is created by the seeder with those permissions', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    expect(governorateStaffPermissions())->toBe(GOVERNORATE_STAFF_DEFAULTS);
});

it('leaves an existing role, edited by the super admin, untouched on re-seed', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Role::findByName(RoleName::GovernorateStaff->value, 'web')->syncPermissions(['external_cases.view']);

    $this->seed(RolesAndPermissionsSeeder::class);

    expect(governorateStaffPermissions())->toBe(['external_cases.view']);
});

describe('migration for an existing database', function () {
    it('creates the missing role with the permissions, and creates the permissions it needs', function () {
        withoutGovernorateStaffRole();
        PermissionModel::query()->whereIn('name', GOVERNORATE_STAFF_PERMISSIONS)->delete();

        governorateStaffMigration()->up();

        expect(governorateStaffPermissions())->toBe(GOVERNORATE_STAFF_PERMISSIONS)
            ->and(PermissionModel::query()->whereIn('name', GOVERNORATE_STAFF_PERMISSIONS)->count())->toBe(9);
    });

    it('never overwrites a role that exists, however often it runs', function () {
        withoutGovernorateStaffRole();
        PermissionModel::findOrCreate('reports.view', 'web');
        Role::findOrCreate(RoleName::GovernorateStaff->value, 'web')->syncPermissions(['reports.view']);

        governorateStaffMigration()->up();
        governorateStaffMigration()->up();

        expect(governorateStaffPermissions())->toBe(['reports.view']);
    });

    it('does not touch another role', function () {
        $manager = Role::findOrCreate(RoleName::SystemManager->value, 'web');
        withoutGovernorateStaffRole();

        governorateStaffMigration()->up();

        expect($manager->permissions()->count())->toBe(0);
    });

    it('reverses by removing the role only while nobody holds it', function () {
        withoutGovernorateStaffRole();
        governorateStaffMigration()->up();
        expect(governorateStaffPermissions())->toBe(GOVERNORATE_STAFF_PERMISSIONS);
        $user = User::factory()->create()->assignRole(RoleName::GovernorateStaff->value);

        governorateStaffMigration()->down();
        expect(Role::query()->where('name', RoleName::GovernorateStaff->value)->exists())->toBeTrue();

        $user->removeRole(RoleName::GovernorateStaff->value);
        governorateStaffMigration()->down();
        expect(Role::query()->where('name', RoleName::GovernorateStaff->value)->exists())->toBeFalse();
    });
});
