<?php

use App\Enums\RoleName;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function budgetGrant(): object
{
    return require database_path('migrations/2026_12_11_400002_grant_budgets_to_system_manager.php');
}

/** @return list<string> */
function heldBudgets(Role $role): array
{
    return $role->permissions()->where('name', 'like', 'budgets.%')->orderBy('name')->pluck('name')->all();
}

it('grants the two budget permissions to the system manager only, once', function () {
    $manager = Role::findOrCreate(RoleName::SystemManager->value, 'web');
    $other = Role::findOrCreate(RoleName::ReportsViewer->value, 'web');

    budgetGrant()->up();
    budgetGrant()->up();

    expect(heldBudgets($manager))->toBe(['budgets.manage', 'budgets.view'])
        ->and(heldBudgets($other))->toBe([])
        ->and(PermissionModel::query()->where('name', 'like', 'budgets.%')->count())->toBe(2);
});

it('reverses cleanly', function () {
    $manager = Role::findOrCreate(RoleName::SystemManager->value, 'web');
    budgetGrant()->up();

    budgetGrant()->down();

    expect(heldBudgets($manager))->toBe([])->and(PermissionModel::query()->where('name', 'like', 'budgets.%')->count())->toBe(0);
});

it('creates the table with the indexes the report and the ledger page use', function () {
    expect(Schema::hasTable('governorate_budget_entries'))->toBeTrue()
        ->and(Schema::hasColumns('governorate_budget_entries', ['governorate_id', 'budget_fund_id', 'currency', 'kind', 'budget_month', 'amount', 'entry_date', 'note', 'created_by']))->toBeTrue()
        ->and(collect(Schema::getIndexes('governorate_budget_entries'))->pluck('name')->all())
        ->toContain('idx_budget_entries_report', 'idx_budget_entries_gov_date', 'idx_budget_entries_created_by', 'idx_budget_entries_month', 'idx_budget_entries_fund_date');
});

it('gives the system manager both permissions from the seeder', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    expect(heldBudgets(Role::findByName(RoleName::SystemManager->value, 'web')))->toBe(['budgets.manage', 'budgets.view']);
});
