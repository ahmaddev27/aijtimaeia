<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

// Holding users.manage is not enough to reach the account of a super admin: the id in the URL is refused (OWASP A01).
// update and access are left out: their form requests validate the body first, and the policy runs right after it
// (a low finding in docs/SECURITY_REVIEW.md: nothing changes, only the status code differs).
it('answers 403 to every account route aimed at a super admin by a manager without that role', function (string $method, string $route) {
    Permission::findOrCreate('users.manage', 'web');
    $manager = User::factory()->create()->givePermissionTo('users.manage');
    $target = AuthorizationHelpers::superAdmin();

    $this->actingAs($manager)->{$method}(route($route, $target))->assertForbidden();

    expect($target->fresh()->only(['is_active', 'password']))->toBe($target->only(['is_active', 'password']));
})->with([
    'show' => ['get', 'admin.users.show'],
    'activate' => ['post', 'admin.users.activate'],
    'deactivate' => ['post', 'admin.users.deactivate'],
    'reset password' => ['post', 'admin.users.reset-password'],
    'reset 2fa' => ['post', 'admin.users.reset-two-factor'],
    'exemption' => ['put', 'admin.users.two-factor-exemption.update'],
]);

it('does not let a signed-in user without permissions reach another account by id', function () {
    $other = User::factory()->create();

    $this->actingAs(User::factory()->create())->get(route('admin.users.show', $other))->assertForbidden();
});
