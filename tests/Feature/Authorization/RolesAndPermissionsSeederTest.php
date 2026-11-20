<?php

use App\Enums\Permission;
use App\Enums\RoleName;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('creates the catalog and the five roles, once, however often it runs', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);

    expect(PermissionModel::count())->toBe(count(Permission::cases()))
        ->and(Role::count())->toBe(5)
        ->and(Role::where('name', RoleName::SuperAdmin->value)->exists())->toBeFalse();
});

it('gives each role its default permissions', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    foreach (RoleName::templates() as $role) {
        $actual = Role::findByName($role->value)->permissions->pluck('name')->sort()->values()->all();
        $expected = collect($role->defaultPermissions())->sort()->values()->all();

        expect($actual)->toBe($expected);
    }
});

it('does not undo the administrator edits to an existing role', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Role::findByName(RoleName::ReportsViewer->value)->syncPermissions([Permission::ReportsView->value]);

    $this->seed(RolesAndPermissionsSeeder::class);

    expect(Role::findByName(RoleName::ReportsViewer->value)->permissions->pluck('name')->all())
        ->toBe([Permission::ReportsView->value]);
});

it('restores a deleted permission without duplicating the others', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    PermissionModel::findByName(Permission::AuditView->value)->delete();

    $this->seed(RolesAndPermissionsSeeder::class);

    expect(PermissionModel::count())->toBe(count(Permission::cases()));
});

it('is part of the database seeder so every environment gets the catalog', function () {
    $this->seed();

    expect(PermissionModel::count())->toBe(count(Permission::cases()))
        ->and(Role::count())->toBe(5);
});
