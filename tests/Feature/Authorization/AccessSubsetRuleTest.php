<?php

use App\Enums\RoleName;
use App\Models\User;
use App\Services\PermissionService;
use App\Services\UserService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    $this->seed(RolesAndPermissionsSeeder::class);
});
afterEach(fn () => FakeViteManifest::remove());

/**
 * @param  list<string>  $permissions
 */
function actorWithRole(array $permissions, string $name = 'دور مخصص تجريبي'): User
{
    $role = Role::create(['name' => $name, 'guard_name' => 'web']);
    $role->givePermissionTo($permissions);

    return tap(User::factory()->create())->assignRole($role);
}

function systemManagerUser(): User
{
    return tap(User::factory()->create())->assignRole(RoleName::SystemManager->value);
}

it('stops a users manager with a few permissions from managing a system manager', function (string $route) {
    $actor = actorWithRole(['users.manage', 'persons.view']);
    $target = systemManagerUser();

    $this->actingAs($actor)->post(route($route, $target))->assertForbidden();
})->with(['admin.users.reset-password', 'admin.users.reset-two-factor', 'admin.users.deactivate', 'admin.users.activate']);

it('stops the same manager from showing, editing and re-roling a system manager', function () {
    $actor = actorWithRole(['users.manage', 'persons.view']);
    $target = systemManagerUser();

    $this->actingAs($actor);
    $this->get(route('admin.users.show', $target))->assertForbidden();
    $this->putJson(route('admin.users.update', $target), ['name' => 'اسم تجريبي', 'username' => 'fake.user'])->assertForbidden();
    $this->putJson(route('admin.users.access.update', $target), ['roles' => []])->assertForbidden();
    expect($target->fresh()->hasRole(RoleName::SystemManager->value))->toBeTrue();
});

it('lets a manager manage a user whose access it holds in full', function () {
    $actor = actorWithRole(['users.manage', 'persons.view', 'persons.update']);
    $target = tap(User::factory()->create())->assignRole(RoleName::DataEntry->value);
    $target->syncRoles([]);
    $target->givePermissionTo('persons.view');

    $this->actingAs($actor)->post(route('admin.users.reset-password', $target))->assertSessionHas('generated_password');
});

it('refuses a role that holds a permission the actor lacks, with an Arabic error', function () {
    $actor = actorWithRole(['users.manage', 'persons.view']);
    $target = User::factory()->create();

    $this->actingAs($actor)
        ->putJson(route('admin.users.access.update', $target), ['roles' => [RoleName::SystemManager->value]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('roles');

    expect($target->fresh()->roles)->toBeEmpty();
});

it('refuses it in the service too, when the request layer is bypassed', function () {
    $actor = actorWithRole(['users.manage', 'persons.view']);
    $target = User::factory()->create();

    expect(fn () => app(UserService::class)->syncAccess($target, $actor, [RoleName::DataEntry->value]))
        ->toThrow(ValidationException::class);
    expect($target->fresh()->roles)->toBeEmpty();
});

it('lets the manager grant a role it fully holds', function () {
    $actor = actorWithRole(['users.manage', ...RoleName::DataEntry->defaultPermissions()]);
    $target = User::factory()->create();

    $this->actingAs($actor)
        ->put(route('admin.users.access.update', $target), ['roles' => [RoleName::DataEntry->value]])
        ->assertSessionHasNoErrors();

    expect($target->fresh()->hasRole(RoleName::DataEntry->value))->toBeTrue();
});

it('marks roles the actor cannot grant on the user screen', function () {
    $actor = actorWithRole(['users.manage', ...RoleName::ReportsViewer->defaultPermissions()]);
    $target = User::factory()->create();

    $this->actingAs($actor)->get(route('admin.users.show', $target))->assertInertia(
        fn (Assert $page) => $page->where('roleOptions', fn ($options) => collect($options)->every(
            fn ($option) => $option['grantable'] === in_array($option['name'], [RoleName::ReportsViewer->value, 'دور مخصص تجريبي'], true),
        )),
    );
});

it('keeps system manager behaviour unchanged', function () {
    $manager = systemManagerUser();
    $target = tap(User::factory()->create())->assignRole(RoleName::DataEntry->value);

    $this->actingAs($manager)->post(route('admin.users.reset-password', $target))->assertSessionHas('generated_password');
    $this->put(route('admin.users.access.update', $target), ['roles' => [RoleName::ReportsViewer->value]])->assertSessionHasNoErrors();
    expect($target->fresh()->hasRole(RoleName::ReportsViewer->value))->toBeTrue();
});

it('keeps super admin protection unchanged', function () {
    $admin = AuthorizationHelpers::superAdmin();

    $this->actingAs(systemManagerUser())->post(route('admin.users.reset-password', $admin))->assertForbidden();
    $this->actingAs(AuthorizationHelpers::superAdmin())->post(route('admin.users.reset-password', $admin))->assertSessionHas('generated_password');
});

it('stops a roles manager from adding a permission it lacks to any role, its own included', function () {
    $actor = actorWithRole(['roles.manage', 'persons.view']);
    $own = Role::findByName('دور مخصص تجريبي', 'web');
    $other = Role::findByName(RoleName::ReportsViewer->value, 'web');
    $this->actingAs($actor);

    $this->put(route('roles.matrix.update'), ['permissions' => [$own->id => ['roles.manage', 'persons.view', 'audit.view']]])
        ->assertSessionHasErrors('role');
    $this->put(route('roles.matrix.update'), ['permissions' => [$other->id => ['reports.view', 'reports.export', 'audit.view']]])
        ->assertSessionHasErrors('role');

    expect($own->fresh()->permissions->pluck('name')->sort()->values()->all())->toBe(['persons.view', 'roles.manage']);
});

it('refuses editing a role that holds more than the actor, even to remove something', function () {
    $actor = actorWithRole(['roles.manage', 'persons.view']);
    $viewer = Role::findByName(RoleName::ReportsViewer->value, 'web');

    $this->actingAs($actor)
        ->put(route('roles.matrix.update'), ['permissions' => [$viewer->id => ['reports.view']]])
        ->assertSessionHasErrors('role');

    expect($viewer->fresh()->permissions)->toHaveCount(2);
});

it('lets a roles manager edit within what it holds and leaves untouched roles alone', function () {
    $actor = actorWithRole(['roles.manage', 'persons.view', 'persons.update']);
    $dataEntry = Role::findByName(RoleName::DataEntry->value, 'web');
    $custom = Role::create(['name' => 'دور ثانٍ تجريبي', 'guard_name' => 'web']);
    $viewer = Role::findByName(RoleName::ReportsViewer->value, 'web');

    $this->actingAs($actor)
        ->put(route('roles.matrix.update'), ['permissions' => [
            $custom->id => ['persons.view', 'persons.update'],
            $viewer->id => ['reports.view', 'reports.export'],
        ]])
        ->assertSessionHasNoErrors();

    expect($custom->fresh()->permissions)->toHaveCount(2)
        ->and($dataEntry->fresh()->permissions)->not->toBeEmpty();
});

it('shows roles read-only unless the actor holds all their permissions', function () {
    $actor = actorWithRole(['roles.manage', 'reports.view', 'reports.export']);

    $this->actingAs($actor)->get(route('roles.index'))->assertInertia(
        fn (Assert $page) => $page->where('roles', fn ($roles) => collect($roles)->every(
            fn ($role) => $role['editable'] === in_array($role['label'], [RoleName::ReportsViewer->label(), 'دور مخصص تجريبي'], true),
        ))->where('grantable', fn ($grantable) => collect($grantable)->sort()->values()->all() === ['reports.export', 'reports.view', 'roles.manage']),
    );
});

it('keeps system manager and super admin able to edit every role but the locked one', function () {
    $viewer = Role::findByName(RoleName::ReportsViewer->value, 'web');

    $this->actingAs(systemManagerUser())
        ->put(route('roles.matrix.update'), ['permissions' => [$viewer->id => ['reports.view']]])
        ->assertSessionHasNoErrors();
    expect($viewer->fresh()->permissions)->toHaveCount(1);

    $this->actingAs(AuthorizationHelpers::superAdmin())
        ->put(route('roles.matrix.update'), ['permissions' => [$viewer->id => ['reports.view', 'reports.export']]])
        ->assertSessionHasNoErrors();
    expect($viewer->fresh()->permissions)->toHaveCount(2);
});

it('computes what one holder lacks from the other', function () {
    $service = app(PermissionService::class);

    expect($service->missing(actorWithRole(['persons.view'], 'دور آخر تجريبي'), ['persons.view', 'audit.view']))->toBe(['audit.view'])
        ->and($service->missing(AuthorizationHelpers::superAdmin(), ['audit.view']))->toBe([]);
});
