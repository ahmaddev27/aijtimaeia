<?php

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

function manager(string ...$extra): User
{
    foreach (['users.manage', ...$extra] as $name) {
        Permission::findOrCreate($name, 'web');
    }

    return User::factory()->create(['name' => 'مدير تجريبي'])->givePermissionTo(['users.manage', ...$extra]);
}

it('creates a user with a one-time password that must be changed', function () {
    $this->actingAs(manager())
        ->post(route('admin.users.store'), ['name' => 'أمل تجريبية', 'username' => 'amal.fake'])
        ->assertSessionHas('generated_password')
        ->assertRedirect();

    $user = User::where('username', 'amal.fake')->firstOrFail();
    $password = session('generated_password');

    expect($user->must_change_password)->toBeTrue()
        ->and($user->is_active)->toBeTrue()
        ->and($user->two_factor_exempt)->toBeFalse()
        ->and(Hash::check($password, $user->password))->toBeTrue()
        ->and(strlen($password))->toBeGreaterThanOrEqual(10);
});

it('shows the one-time password only once', function () {
    $actor = manager();
    $this->actingAs($actor)->post(route('admin.users.store'), ['name' => 'أمل', 'username' => 'once.fake']);
    $user = User::where('username', 'once.fake')->firstOrFail();

    $this->get(route('admin.users.show', $user))
        ->assertInertia(fn (Assert $page) => $page->where('generatedPassword', fn ($v) => is_string($v) && $v !== ''));
    $this->get(route('admin.users.show', $user))
        ->assertInertia(fn (Assert $page) => $page->where('generatedPassword', null));
});

it('answers 422 with an Arabic message for a duplicate username', function () {
    User::factory()->create(['username' => 'dup.fake']);

    $this->actingAs(manager())
        ->postJson(route('admin.users.store'), ['name' => 'س', 'username' => 'dup.fake'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.username.0', 'اسم المستخدم مستخدم من قبل.');
});

it('rejects a username with unsupported characters', function () {
    $this->actingAs(manager())
        ->postJson(route('admin.users.store'), ['name' => 'س', 'username' => 'bad name'])
        ->assertJsonValidationErrors('username');
});

it('updates the name and username and ignores the own username in the unique rule', function () {
    $target = User::factory()->create(['username' => 'old.fake']);

    $this->actingAs(manager())
        ->put(route('admin.users.update', $target), ['name' => 'اسم جديد', 'username' => 'old.fake'])
        ->assertSessionHasNoErrors();

    expect($target->fresh()->name)->toBe('اسم جديد');
});

it('filters the list by search, role and status', function () {
    Role::findOrCreate(RoleName::DataEntry->value, 'web');
    User::factory()->create(['name' => 'ليلى', 'username' => 'layla.fake'])->assignRole(RoleName::DataEntry->value);
    User::factory()->create(['name' => 'سامي', 'username' => 'sami.fake']);
    User::factory()->inactive()->create(['name' => 'رنا', 'username' => 'rana.fake']);

    $names = fn (array $query) => collect(
        $this->actingAs(manager())->get(route('admin.users.index', $query))->viewData('page')['props']['users']['data'],
    )->pluck('username')->all();

    expect($names(['search' => 'layla']))->toBe(['layla.fake'])
        ->and($names(['role' => RoleName::DataEntry->value]))->toBe(['layla.fake'])
        ->and($names(['status' => 'inactive']))->toBe(['rana.fake'])
        ->and($names(['search' => '%']))->toBe([]);
});

it('never lists super admins, even to a super admin', function () {
    Role::findOrCreate(RoleName::SuperAdmin->value, 'web');
    $superAdmin = User::factory()->create(['username' => 'root.fake'])->assignRole(RoleName::SuperAdmin->value);
    User::factory()->create(['username' => 'plain.fake']);

    $names = fn (User $viewer, array $query = []) => collect(
        $this->actingAs($viewer)->get(route('admin.users.index', $query))->viewData('page')['props']['users']['data'],
    )->pluck('username')->all();

    expect($names(manager()))->toContain('plain.fake')->not->toContain('root.fake')
        ->and($names($superAdmin))->not->toContain('root.fake')
        ->and($names(manager(), ['role' => RoleName::SuperAdmin->value]))->toBe([]);

    $this->actingAs($superAdmin)->get(route('admin.users.index'))->assertInertia(
        fn (Assert $page) => $page->where('roles', fn ($roles) => ! collect($roles)->contains('name', RoleName::SuperAdmin->value)),
    );
});

it('sends the last login of every listed user, empty for one who never signed in', function () {
    $this->freezeTime();
    $seen = User::factory()->create(['username' => 'seen.fake', 'last_login_at' => now()->subHour()]);
    User::factory()->create(['username' => 'never.fake', 'last_login_at' => null]);

    $this->actingAs(manager())->get(route('admin.users.index'))
        ->assertInertia(fn (Assert $page) => $page->where('users.data', function ($rows) use ($seen) {
            $byName = collect($rows)->pluck('last_login_at', 'username');

            return $byName['seen.fake'] === $seen->last_login_at->toIso8601String() && $byName['never.fake'] === null;
        }));
});

it('never sends secrets in the list', function () {
    User::factory()->withTwoFactor()->create();

    $this->actingAs(manager())->get(route('admin.users.index'))
        ->assertInertia(fn (Assert $page) => $page->missing('users.data.0.two_factor_secret')->missing('users.data.0.password'));
});

it('logs a deactivated user out on their next request and refuses their login', function () {
    $victim = User::factory()->create(['username' => 'off.fake']);
    $this->actingAs(manager())->post(route('admin.users.deactivate', $victim))->assertSessionHasNoErrors();

    expect($victim->fresh()->is_active)->toBeFalse();

    auth()->logout();
    $this->actingAs($victim->fresh())->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();

    $this->post(route('login.store'), ['username' => 'off.fake', 'password' => 'password'])->assertSessionHasErrors();
    $this->assertGuest();
});

it('reactivates a user', function () {
    $user = User::factory()->inactive()->create();

    $this->actingAs(manager())->post(route('admin.users.activate', $user));

    expect($user->fresh()->is_active)->toBeTrue();
});

it('refuses to deactivate your own account', function () {
    $actor = manager();

    $this->actingAs($actor)->post(route('admin.users.deactivate', $actor))->assertSessionHasErrors('user');

    expect($actor->fresh()->is_active)->toBeTrue();
});

it('keeps a manager from deactivating a super admin', function () {
    $admin = AuthorizationHelpers::superAdmin();

    $this->actingAs(manager())->post(route('admin.users.deactivate', $admin))->assertForbidden();

    expect($admin->fresh()->is_active)->toBeTrue();
});

it('lets a super admin deactivate another super admin while one stays active', function () {
    $first = AuthorizationHelpers::superAdmin();
    $second = tap(User::factory()->create())->assignRole(RoleName::SuperAdmin->value);

    $this->actingAs($first)->post(route('admin.users.deactivate', $second))->assertSessionHasNoErrors();

    expect($second->fresh()->is_active)->toBeFalse();
});

it('resets the password to a new one-time password and flags the change', function () {
    $user = User::factory()->create(['remember_token' => 'abc']);
    $old = $user->password;

    $this->actingAs(manager())->post(route('admin.users.reset-password', $user))->assertSessionHas('generated_password');

    $fresh = $user->fresh();
    expect($fresh->must_change_password)->toBeTrue()
        ->and($fresh->password)->not->toBe($old)
        ->and($fresh->remember_token)->not->toBe('abc')
        ->and(Hash::check(session('generated_password'), $fresh->password))->toBeTrue();
});

it('resets two-factor, wiping the secret, recovery codes and confirmation date', function () {
    $user = User::factory()->requiresTwoFactor()->withTwoFactor()->create(['username' => 'twofa.fake']);

    $this->actingAs(manager())->post(route('admin.users.reset-two-factor', $user))->assertSessionHasNoErrors();

    $fresh = $user->fresh();
    expect($fresh->two_factor_secret)->toBeNull()
        ->and($fresh->two_factor_recovery_codes)->toBeNull()
        ->and($fresh->two_factor_confirmed_at)->toBeNull()
        ->and($fresh->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

it('sends a user whose two-factor was reset to set it up again, and old recovery codes fail', function () {
    $user = User::factory()->requiresTwoFactor()->withTwoFactor()->create([
        'username' => 'redo.fake',
        'two_factor_recovery_codes' => encrypt(json_encode(['aaaaaaaaaa-bbbbbbbbbb'])),
    ]);
    $this->actingAs(manager())->post(route('admin.users.reset-two-factor', $user));
    auth()->logout();

    config(['auth.two_factor_required' => true]);
    $this->post(route('login.store'), ['username' => 'redo.fake', 'password' => 'password']);
    $this->get(route('dashboard'))->assertRedirect(route('security.edit'));

    auth()->logout();
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'aaaaaaaaaa-bbbbbbbbbb'])->assertSessionHasErrors();
});

it('lets only the super admin toggle the two-factor exemption', function () {
    $target = User::factory()->requiresTwoFactor()->create();

    $this->actingAs(manager())
        ->put(route('admin.users.two-factor-exemption.update', $target), ['exempt' => true])
        ->assertForbidden();
    expect($target->fresh()->two_factor_exempt)->toBeFalse();

    $this->actingAs(AuthorizationHelpers::superAdmin())
        ->put(route('admin.users.two-factor-exemption.update', $target), ['exempt' => true])
        ->assertSessionHasNoErrors();
    expect($target->fresh()->two_factor_exempt)->toBeTrue();

    $this->put(route('admin.users.two-factor-exemption.update', $target), ['exempt' => false]);
    expect($target->fresh()->two_factor_exempt)->toBeFalse();
});

it('assigns roles and shows the permissions those roles grant', function () {
    Role::findOrCreate(RoleName::ReportsViewer->value, 'web')->givePermissionTo(
        Permission::findOrCreate('reports.view', 'web'),
    );
    $target = User::factory()->create();

    $this->actingAs(manager('reports.view'))->put(route('admin.users.access.update', $target), [
        'roles' => [RoleName::ReportsViewer->value],
    ])->assertSessionHasNoErrors();

    $this->get(route('admin.users.show', $target))->assertInertia(function (Assert $page) {
        $page->where('assignedRoles', [RoleName::ReportsViewer->value])
            ->where('rolePermissions.'.RoleName::ReportsViewer->value, ['reports.view'])
            ->missing('directPermissions')
            ->missing('effectivePermissions');
    });
});

it('ignores a direct permissions payload and leaves the user without direct permissions', function () {
    Role::findOrCreate(RoleName::ReportsViewer->value, 'web');
    $target = User::factory()->create();

    $this->actingAs(manager('reports.view'))->put(route('admin.users.access.update', $target), [
        'roles' => [RoleName::ReportsViewer->value],
        'permissions' => ['persons.view'],
    ])->assertSessionHasNoErrors();

    expect($target->fresh()->getDirectPermissions())->toHaveCount(0)
        ->and($target->fresh()->hasRole(RoleName::ReportsViewer->value))->toBeTrue();
});

it('rejects an unknown role', function () {
    $target = User::factory()->create();

    $this->actingAs(manager())
        ->putJson(route('admin.users.access.update', $target), ['roles' => ['nope']])
        ->assertJsonValidationErrors(['roles.0']);
});

it('answers 403 on the access update without users.manage', function () {
    $target = User::factory()->create();

    $this->actingAs(User::factory()->create())
        ->put(route('admin.users.access.update', $target), ['roles' => []])
        ->assertForbidden();
});

it('stops a non super admin from handing out the super admin role', function () {
    Role::findOrCreate(RoleName::SuperAdmin->value, 'web');
    $target = User::factory()->create();

    $this->actingAs(manager())->put(route('admin.users.access.update', $target), [
        'roles' => [RoleName::SuperAdmin->value],
    ])->assertForbidden();

    expect($target->fresh()->hasRole(RoleName::SuperAdmin->value))->toBeFalse();
});

it('stops a non super admin from changing their own roles', function () {
    $manager = manager();
    Role::findOrCreate(RoleName::ReportsViewer->value, 'web');

    $this->actingAs($manager)->put(route('admin.users.access.update', $manager), [
        'roles' => [RoleName::ReportsViewer->value],
    ])->assertForbidden();

    expect($manager->fresh()->getDirectPermissions()->pluck('name')->all())->toBe(['users.manage'])
        ->and($manager->fresh()->roles)->toBeEmpty();
});

it('stops a non super admin from managing a super admin account', function () {
    $admin = AuthorizationHelpers::superAdmin();

    $this->actingAs(manager())->post(route('admin.users.reset-password', $admin))->assertForbidden();
    $this->get(route('admin.users.show', $admin))->assertForbidden();
});

it('refuses to strip the super admin role from the last super admin', function () {
    $admin = AuthorizationHelpers::superAdmin();

    $this->actingAs($admin)->put(route('admin.users.access.update', $admin), ['roles' => []])
        ->assertSessionHasErrors('user');

    expect($admin->fresh()->hasRole(RoleName::SuperAdmin->value))->toBeTrue();
});

it('lists every permission under the super admin role', function () {
    $admin = AuthorizationHelpers::superAdmin();

    $this->actingAs($admin)->get(route('admin.users.show', $admin))->assertInertia(
        fn (Assert $page) => $page->has('rolePermissions.'.RoleName::SuperAdmin->value, count(App\Enums\Permission::cases()))
            ->where('canToggleExemption', true)->where('twoFactorRequired', false),
    );
});

it('answers 403 before validation when an unauthorised manager sends an empty body', function (string $method, string $route) {
    $superAdmin = User::factory()->create();
    $superAdmin->assignRole(Role::findOrCreate(RoleName::SuperAdmin->value, 'web'));

    $this->actingAs(manager())
        ->json($method, route($route, $superAdmin), [])
        ->assertForbidden();
})->with([
    'details' => ['PUT', 'admin.users.update'],
    'access' => ['PUT', 'admin.users.access.update'],
]);

it('still validates the body for an authorised manager', function (string $route) {
    $this->actingAs(manager())
        ->putJson(route($route, User::factory()->create()), [])
        ->assertUnprocessable();
})->with(['admin.users.update', 'admin.users.access.update']);

it('opens the list with the new-user dialog at the create address', function () {
    $this->actingAs(manager())
        ->get(route('admin.users.create'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/users/index')
            ->where('open_create', true));

    $this->get(route('admin.users.index'))
        ->assertInertia(fn (Assert $page) => $page->where('open_create', false));
});
