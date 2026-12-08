<?php

use App\Enums\AccountType;
use App\Enums\RoleName;
use App\Models\Governorate;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function convertMigration(): object
{
    return require database_path('migrations/2026_12_12_100002_convert_governorate_staff_to_governorate_accounts.php');
}

/** The role as the old (#249) catalog left it: the portal pair plus the main-panel permissions. */
function oldRole(): Role
{
    $names = ['member_requests.view', 'member_requests.review', 'external_cases.view', 'external_cases.create', 'intake_tickets.manage', 'intake_tickets.set_quota', 'member_requests.toggle_intake', 'persons.view'];

    foreach ($names as $name) {
        Permission::findOrCreate($name, 'web');
    }

    return Role::findOrCreate(RoleName::GovernorateStaff->value, 'web')->syncPermissions($names);
}

function holder(?Governorate $governorate): User
{
    return User::factory()->create(['governorate_id' => $governorate?->id, 'account_type' => AccountType::Staff])
        ->assignRole(RoleName::GovernorateStaff->value);
}

it('turns every holder into a governorate account and trims the role to the portal pair', function () {
    $role = oldRole();
    $first = holder(Governorate::factory()->create());
    $second = holder(Governorate::factory()->create());
    $bystander = User::factory()->create();

    convertMigration()->up();

    expect($first->fresh()->account_type)->toBe(AccountType::Governorate)
        ->and($second->fresh()->account_type)->toBe(AccountType::Governorate)
        ->and($bystander->fresh()->account_type)->toBe(AccountType::Staff)
        ->and($role->fresh()->permissions->pluck('name')->sort()->values()->all())
        ->toBe(['member_requests.review', 'member_requests.view', 'persons.view']);
});

it('is safe to run again', function () {
    oldRole();
    $account = holder(Governorate::factory()->create());

    convertMigration()->up();
    convertMigration()->up();

    expect($account->fresh()->account_type)->toBe(AccountType::Governorate)
        ->and(Role::findByName(RoleName::GovernorateStaff->value)->permissions)->toHaveCount(3);
});

it('stops and changes nothing when two accounts share a governorate', function () {
    $role = oldRole();
    $governorate = Governorate::factory()->create();
    $a = holder($governorate);
    $b = holder($governorate);

    expect(fn () => convertMigration()->up())->toThrow(RuntimeException::class, (string) $a->id);

    expect($a->fresh()->account_type)->toBe(AccountType::Staff)
        ->and($b->fresh()->account_type)->toBe(AccountType::Staff)
        ->and($role->fresh()->permissions)->toHaveCount(8);
});

it('stops and changes nothing when a holder has no governorate', function () {
    $role = oldRole();
    $ok = holder(Governorate::factory()->create());
    holder(null);

    expect(fn () => convertMigration()->up())->toThrow(RuntimeException::class);

    expect($ok->fresh()->account_type)->toBe(AccountType::Staff)
        ->and($role->fresh()->permissions)->toHaveCount(8);
});

it('refuses a second account for one governorate at the database level', function () {
    $governorate = Governorate::factory()->create();
    User::factory()->governorateAccount($governorate)->create();

    expect(fn () => User::factory()->governorateAccount($governorate)->create())->toThrow(UniqueConstraintViolationException::class);
    expect(DB::table('users')->whereNotNull('governorate_account_key')->count())->toBe(1);
});
