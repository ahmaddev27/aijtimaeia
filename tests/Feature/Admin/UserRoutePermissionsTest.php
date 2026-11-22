<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

/**
 * @return array<string, array{0: string, 1: string}>
 */
function userRoutes(): array
{
    return [
        'index' => ['get', 'admin.users.index'],
        'create' => ['get', 'admin.users.create'],
        'store' => ['post', 'admin.users.store'],
        'show' => ['get', 'admin.users.show'],
        'update' => ['put', 'admin.users.update'],
        'access' => ['put', 'admin.users.access.update'],
        'activate' => ['post', 'admin.users.activate'],
        'deactivate' => ['post', 'admin.users.deactivate'],
        'reset password' => ['post', 'admin.users.reset-password'],
        'reset 2fa' => ['post', 'admin.users.reset-two-factor'],
        'exemption' => ['put', 'admin.users.two-factor-exemption.update'],
    ];
}

it('answers 403 on every user-management route without users.manage', function (string $method, string $name) {
    $target = User::factory()->create();
    $this->actingAs(User::factory()->create());

    $this->call($method, route($name, ['user' => $target->id]))->assertForbidden();
})->with(userRoutes());

it('redirects guests to the login page on every user-management route', function (string $method, string $name) {
    $this->call($method, route($name, ['user' => 1]))->assertRedirect(route('login'));
})->with(userRoutes());

it('lists every user-management route in the shared route-permission inventory', function () {
    $inventory = [
        ...array_column(AuthorizationHelpers::guardedRoutes(), 0),
        ...AuthorizationHelpers::guardedRoutesTestedElsewhere(),
    ];

    expect(array_diff(array_column(userRoutes(), 1), $inventory))->toBe([]);
});

it('lets the users.manage holder open the list', function () {
    Permission::findOrCreate('users.manage', 'web');
    $this->actingAs(User::factory()->create()->givePermissionTo('users.manage'));

    $this->get(route('admin.users.index'))->assertOk();
});
