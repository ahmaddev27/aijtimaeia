<?php

use App\Enums\Permission;
use App\Enums\PermissionGroup;
use App\Enums\RoleName;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function grantMigration(): object
{
    return require database_path('migrations/2026_12_07_100005_grant_external_cases_to_system_manager.php');
}

function externalKeys(): array
{
    return array_map(fn (Permission $p): string => $p->value, Permission::inGroup(PermissionGroup::ExternalCases));
}

function heldBy(string $role): array
{
    return Role::findByName($role, 'web')->permissions()->where('name', 'like', 'external_cases.%')->orderBy('name')->pluck('name')->all();
}

it('grants the nine permissions to the system manager and to nobody else', function () {
    $manager = Role::findOrCreate(RoleName::SystemManager->value, 'web');
    $other = Role::findOrCreate(RoleName::ReportsViewer->value, 'web');

    grantMigration()->up();

    // The historical step still grants the permission that #365 retires later, so it is part of what this step grants.
    $expected = [...externalKeys(), 'external_cases.review'];
    sort($expected);
    expect(heldBy($manager->name))->toBe($expected)->and(heldBy($other->name))->toBe([]);
});

it('is idempotent: running it twice grants each permission once', function () {
    $manager = Role::findOrCreate(RoleName::SystemManager->value, 'web');

    grantMigration()->up();
    grantMigration()->up();

    expect(heldBy($manager->name))->toHaveCount(9)
        ->and(PermissionModel::query()->where('name', 'like', 'external_cases.%')->count())->toBe(9);
});

it('creates the permissions even when the system manager role does not exist yet', function () {
    grantMigration()->up();

    expect(PermissionModel::query()->where('name', 'like', 'external_cases.%')->count())->toBe(9)
        ->and(Role::query()->where('name', RoleName::SystemManager->value)->exists())->toBeFalse();
});

it('does not touch the permissions the system manager already holds', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $before = Role::findByName(RoleName::SystemManager->value, 'web')->permissions()->count();

    grantMigration()->up();

    expect(Role::findByName(RoleName::SystemManager->value, 'web')->permissions()->count())->toBe($before + 1);
});

it('reverses cleanly and leaves the other permissions alone', function () {
    $manager = Role::findOrCreate(RoleName::SystemManager->value, 'web')->givePermissionTo(PermissionModel::findOrCreate('reports.view', 'web'));
    grantMigration()->up();

    grantMigration()->down();

    expect(PermissionModel::query()->where('name', 'like', 'external_cases.%')->count())->toBe(0)
        ->and($manager->fresh()->permissions->pluck('name')->all())->toBe(['reports.view']);
});

it('is reversible and repeatable: up, down, up gives the same result', function () {
    $manager = Role::findOrCreate(RoleName::SystemManager->value, 'web');

    grantMigration()->up();
    grantMigration()->down();
    grantMigration()->up();

    expect(heldBy($manager->name))->toHaveCount(9);
});
