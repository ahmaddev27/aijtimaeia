<?php

use App\Enums\RoleName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

const SL_TABLES = ['saved_lists', 'saved_list_files', 'saved_list_rows'];

const SL_PERMISSIONS = ['saved_lists.manage', 'saved_lists.view'];

function slTablesMigration(): object
{
    return require database_path('migrations/2026_12_26_100001_create_saved_lists_tables.php');
}

function slWidenMigration(): object
{
    return require database_path('migrations/2026_12_28_100001_widen_saved_list_tables.php');
}

function slDropKindMigration(): object
{
    return require database_path('migrations/2026_12_28_100002_drop_saved_list_kind.php');
}

function slGrantMigration(): object
{
    return require database_path('migrations/2026_12_26_100002_add_saved_lists_permissions.php');
}

/** @return list<string> */
function slTableNames(): array
{
    return collect(Schema::getTableListing())->sort()->values()->all();
}

/** @return list<string> */
function slHeldBy(Role $role): array
{
    return $role->fresh()->permissions->pluck('name')->sort()->values()->all();
}

it('drops its three tables on down() and brings them back on up(), touching no other table', function () {
    $migration = slTablesMigration();
    $before = slTableNames();

    try {
        $migration->down();

        expect(array_filter(SL_TABLES, Schema::hasTable(...)))->toBe([])
            ->and(count(slTableNames()))->toBe(count($before) - count(SL_TABLES));
    } finally {
        if (! Schema::hasTable('saved_lists')) {
            $migration->up();
            slWidenMigration()->up();
            slDropKindMigration()->up();
        }
    }

    expect(slTableNames())->toBe($before);
});

it('widens the rows before the switch and drops the kind of a list after it', function () {
    $added = ['phone_secondary_text', 'sector_text', 'region_text', 'gender_text', 'diff_fields'];

    expect(Schema::hasColumns('saved_list_rows', $added))->toBeTrue()
        ->and(Schema::hasColumn('saved_lists', 'kind'))->toBeFalse();

    try {
        slDropKindMigration()->down();
        expect(Schema::hasColumn('saved_lists', 'kind'))->toBeTrue();
    } finally {
        Schema::hasColumn('saved_lists', 'kind') && slDropKindMigration()->up();
    }
});

it('gives both permissions to the system manager and to nobody else, however often it runs', function () {
    $manager = Role::findOrCreate(RoleName::SystemManager->value, 'web');
    $other = Role::findOrCreate(RoleName::ReportsViewer->value, 'web');
    slGrantMigration()->down();

    slGrantMigration()->up();
    slGrantMigration()->up();

    expect(slHeldBy($manager))->toBe(SL_PERMISSIONS)
        ->and(slHeldBy($other))->toBe([])
        ->and(PermissionModel::query()->whereIn('name', SL_PERMISSIONS)->count())->toBe(2);
});

it('takes its permissions back and leaves the others', function () {
    $manager = Role::findOrCreate(RoleName::SystemManager->value, 'web')->givePermissionTo(PermissionModel::findOrCreate('reports.view', 'web'));
    slGrantMigration()->up();

    slGrantMigration()->down();

    expect(PermissionModel::query()->whereIn('name', SL_PERMISSIONS)->count())->toBe(0)
        ->and(slHeldBy($manager))->toBe(['reports.view']);
});
