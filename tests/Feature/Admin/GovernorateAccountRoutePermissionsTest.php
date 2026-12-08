<?php

use App\Models\MemberRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeViteManifest;
use Tests\Support\GovernorateTestKit as Kit;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    IntakeTestKit::useKey();
});
afterEach(fn () => FakeViteManifest::remove());

it('answers 403 on every governorate-accounts route without users.manage', function (string $method, string $name) {
    $account = Kit::account();
    $this->actingAs(User::factory()->create());

    $this->call($method, route($name, ['user' => $account->id]))->assertForbidden();
})->with([
    'store' => ['post', 'admin.governorate-accounts.store'],
    'reset password' => ['post', 'admin.governorate-accounts.reset-password'],
    'reset 2fa' => ['post', 'admin.governorate-accounts.reset-two-factor'],
    'activate' => ['post', 'admin.governorate-accounts.activate'],
    'deactivate' => ['post', 'admin.governorate-accounts.deactivate'],
]);

it('answers 403 on the portal member-request routes to staff and to a governorate account without the permission', function () {
    $account = Kit::account();
    $request = MemberRequest::factory()->create(['governorate_id' => $account->governorate_id]);

    $this->actingAs(Kit::manager(['users.manage', 'member_requests.view']));
    $this->get(route('governorate.member-requests.index'))->assertForbidden();
    $this->get(route('governorate.member-requests.show', $request->id))->assertForbidden();

    $this->flushSession();
    $account->syncRoles([]);
    $this->actingAs($account->refresh());
    $this->get(route('governorate.member-requests.index'))->assertForbidden();
    $this->get(route('governorate.member-requests.show', $request->id))->assertForbidden();
});
