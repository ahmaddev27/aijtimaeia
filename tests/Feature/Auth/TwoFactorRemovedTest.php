<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AuthorizationHelpers;

uses(RefreshDatabase::class);

it('signs a normal user straight in to the dashboard, with no challenge step', function () {
    $user = User::factory()->create(['username' => 'amal.test']);

    $this->post(route('login.store'), ['username' => 'amal.test', 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
    $this->get(route('dashboard'))->assertOk();
});

it('answers 404 on every old two-factor address, signed in as the super admin', function (string $method, string $uri) {
    $this->actingAs(AuthorizationHelpers::superAdmin());

    $this->call($method, $uri)->assertNotFound();
})->with([
    'challenge page' => ['GET', '/two-factor-challenge'],
    'challenge answer' => ['POST', '/two-factor-challenge'],
    'enable' => ['POST', '/user/two-factor-authentication'],
    'disable' => ['DELETE', '/user/two-factor-authentication'],
    'confirm' => ['POST', '/user/confirmed-two-factor-authentication'],
    'qr code' => ['GET', '/user/two-factor-qr-code'],
    'secret key' => ['GET', '/user/two-factor-secret-key'],
    'recovery codes' => ['GET', '/user/two-factor-recovery-codes'],
    'new recovery codes' => ['POST', '/user/two-factor-recovery-codes'],
    'settings qr code' => ['GET', '/settings/security/qr-code'],
    'admin user reset' => ['POST', '/admin/users/1/reset-two-factor'],
    'admin user exemption' => ['PUT', '/admin/users/1/two-factor-exemption'],
    'admin governorate account reset' => ['POST', '/admin/governorate-accounts/1/reset-two-factor'],
]);

it('answers 404 on the challenge address for a visitor too', function () {
    $this->get('/two-factor-challenge')->assertNotFound();
});
