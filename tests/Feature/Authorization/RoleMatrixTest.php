<?php

use App\Enums\Permission;
use App\Enums\RoleName;
use App\Models\User;
use App\Services\RoleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\AuthorizationHelpers;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    test()->actingAs(AuthorizationHelpers::superAdmin());
});

function roleNamed(string $name): Role
{
    return Role::findByName($name, 'web');
}

/**
 * @return list<string>
 */
function permissionsOf(string $name): array
{
    return roleNamed($name)->permissions()->orderBy('name')->pluck('name')->all();
}

it('loads the matrix in at most 3 queries', function () {
    Role::create(['name' => 'دور تجريبي', 'guard_name' => 'web']);
    auth()->user()->loadMissing('roles');
    DB::flushQueryLog();
    DB::enableQueryLog();

    $matrix = app(RoleService::class)->matrix(auth()->user());

    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(3)
        ->and($matrix['roles'])->toHaveCount(7)
        ->and($matrix['groups'][0]['label'])->toBe('الهيكل');
});

it('lists permissions by Arabic label, with the super admin first and fully granted', function () {
    $matrix = app(RoleService::class)->matrix(auth()->user());

    expect($matrix['roles'][0]['locked'])->toBeTrue()
        ->and($matrix['roles'][0]['permissions'])->toHaveCount(count(Permission::cases()))
        ->and($matrix['groups'][0]['permissions'][0]['label'])->toBe('عرض الهيكل');
});

it('saves only the differences and leaves other roles untouched', function () {
    $before = permissionsOf(RoleName::ReportsViewer->value);
    $dataEntry = roleNamed(RoleName::DataEntry->value);

    test()->put(route('roles.matrix.update'), ['permissions' => [
        $dataEntry->id => ['persons.view', 'reports.view'],
    ]])->assertRedirect();

    expect(permissionsOf(RoleName::DataEntry->value))->toBe(['persons.view', 'reports.view'])
        ->and(permissionsOf(RoleName::ReportsViewer->value))->toBe($before);
});

it('rejects an unknown permission key', function () {
    $role = roleNamed(RoleName::DataEntry->value);

    test()->put(route('roles.matrix.update'), ['permissions' => [$role->id => ['nope.nope']]])
        ->assertSessionHasErrors('permissions.'.$role->id.'.0');
});

it('does not let the super admin role be edited through the matrix', function () {
    $super = Role::findOrCreate(RoleName::SuperAdmin->value, 'web');

    test()->put(route('roles.matrix.update'), ['permissions' => [$super->id => ['persons.view']]])
        ->assertSessionHasErrors('role');

    expect($super->permissions()->count())->toBe(0);
});

it('rolls back the whole save when one role is refused', function () {
    $super = Role::findOrCreate(RoleName::SuperAdmin->value, 'web');
    $dataEntry = roleNamed(RoleName::DataEntry->value);
    $before = permissionsOf(RoleName::DataEntry->value);

    test()->put(route('roles.matrix.update'), ['permissions' => [
        $dataEntry->id => ['reports.view'],
        $super->id => [],
    ]]);

    expect(permissionsOf(RoleName::DataEntry->value))->toBe($before);
});

it('applies a saved change to users on their next request', function () {
    $custom = Role::create(['name' => 'دور مراجعة', 'guard_name' => 'web']);
    $member = User::factory()->create()->assignRole($custom);

    test()->actingAs($member)->get(route('roles.index'))->assertForbidden();

    test()->actingAs(AuthorizationHelpers::superAdmin())
        ->put(route('roles.matrix.update'), ['permissions' => [$custom->id => ['roles.manage']]])
        ->assertRedirect();

    test()->actingAs(User::query()->find($member->id))->get(route('roles.index'))->assertOk();
});

it('flushes the permission cache after the commit', function () {
    $registrar = app(PermissionRegistrar::class);
    $dataEntry = roleNamed(RoleName::DataEntry->value);
    $registrar->getPermissions();
    expect(Cache::store()->has(config('permission.cache.key')))->toBeTrue();

    app(RoleService::class)->syncMatrix([$dataEntry->id => ['reports.view']], auth()->user());

    expect(Cache::store()->has(config('permission.cache.key')))->toBeFalse();
});

it('creates a role and refuses a duplicate name', function () {
    test()->post(route('roles.store'), ['name' => 'مراجع ميداني'])->assertRedirect();
    expect(Role::where('name', 'مراجع ميداني')->exists())->toBeTrue();

    test()->post(route('roles.store'), ['name' => 'مراجع ميداني'])->assertSessionHasErrors('name');
});

it('renames a custom role but not a built-in one', function () {
    $custom = Role::create(['name' => 'قديم', 'guard_name' => 'web']);

    test()->put(route('roles.update', $custom->id), ['name' => 'جديد'])->assertRedirect();
    expect($custom->fresh()->name)->toBe('جديد');

    test()->put(route('roles.update', roleNamed(RoleName::DataEntry->value)->id), ['name' => 'اسم آخر'])
        ->assertSessionHasErrors('role');
    expect(Role::where('name', RoleName::DataEntry->value)->exists())->toBeTrue();
});

it('deletes an unassigned custom role', function () {
    $custom = Role::create(['name' => 'مؤقت', 'guard_name' => 'web']);

    test()->delete(route('roles.destroy', $custom->id))->assertRedirect();

    expect(Role::where('name', 'مؤقت')->exists())->toBeFalse();
});

it('refuses to delete an assigned role with an Arabic message', function () {
    $custom = Role::create(['name' => 'مسند', 'guard_name' => 'web']);
    User::factory()->create()->assignRole($custom);

    test()->delete(route('roles.destroy', $custom->id))
        ->assertSessionHasErrors(['role' => 'لا يمكن حذف دور مُسند إلى 1 مستخدم. انقل المستخدمين إلى دور آخر أولاً.']);

    expect(Role::where('name', 'مسند')->exists())->toBeTrue();
});

it('never deletes the super admin or a built-in role', function () {
    $super = Role::findOrCreate(RoleName::SuperAdmin->value, 'web');
    $count = Role::count();

    test()->delete(route('roles.destroy', $super->id))->assertSessionHasErrors('role');
    test()->delete(route('roles.destroy', roleNamed(RoleName::ReportsViewer->value)->id))->assertSessionHasErrors('role');

    expect(Role::count())->toBe($count);
});

it('shows the matrix page with its props', function () {
    test()->get(route('roles.index'))->assertOk()->assertInertia(fn ($page) => $page
        ->component('admin/roles/index')
        ->has('roles', 6)
        ->has('groups', 6));
});

it('audits role creation, rename, deletion and permission changes in the same transaction', function () {
    $service = app(RoleService::class);
    $service->create('دور مراقبة');
    $role = Role::findByName('دور مراقبة', 'web');
    $service->rename($role->id, 'دور مراقبة 2');
    $service->syncMatrix([$role->id => ['audit.view']], auth()->user());
    $service->delete($role->id);

    expect(Activity::query()->where('log_name', 'settings')->orderBy('id')->pluck('event')->all())
        ->toBe(['created', 'updated', 'permissions_changed', 'deleted']);
});

it('keeps no audit entry when the matrix save fails', function () {
    $before = Activity::query()->count();
    $viewer = roleNamed('super_admin');

    expect(fn () => app(RoleService::class)->syncMatrix([$viewer->id => ['audit.view']], auth()->user()))->toThrow(Exception::class);
    expect(Activity::query()->count())->toBe($before);
});
