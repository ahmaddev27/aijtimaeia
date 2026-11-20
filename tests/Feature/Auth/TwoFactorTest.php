<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function twoFactorUser(): User
{
    return User::factory()->requiresTwoFactor()->withTwoFactor()->create([
        'username' => 'amal.test',
        'two_factor_recovery_codes' => encrypt(json_encode(['aaaaaaaaaa-bbbbbbbbbb', 'cccccccccc-dddddddddd'])),
    ]);
}

function passwordStep(): void
{
    test()->post(route('login.store'), ['username' => 'amal.test', 'password' => 'password']);
}

it('redirects a 2FA user to the challenge after the password step', function () {
    twoFactorUser();

    $this->post(route('login.store'), ['username' => 'amal.test', 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));

    $this->assertGuest();
    $this->get(route('two-factor.login'))
        ->assertInertia(fn (Assert $page) => $page->component('auth/two-factor-challenge'));
});

it('redirects the challenge page to login for guests', function () {
    $this->get(route('two-factor.login'))->assertRedirect(route('login'));
});

it('accepts a recovery code only once', function () {
    $user = twoFactorUser();

    passwordStep();
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'aaaaaaaaaa-bbbbbbbbbb'])
        ->assertRedirect(route('dashboard', absolute: false));
    $this->assertAuthenticatedAs($user);

    $this->post(route('logout'));

    passwordStep();
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'aaaaaaaaaa-bbbbbbbbbb'])
        ->assertSessionHasErrors('recovery_code');
    $this->assertGuest();
});

it('rejects a wrong recovery code', function () {
    twoFactorUser();

    passwordStep();
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'zzzzzzzzzz-zzzzzzzzzz'])
        ->assertSessionHasErrors('recovery_code');
});

it('enables 2FA as an unconfirmed secret and serves the QR as a data URI', function () {
    $user = User::factory()->requiresTwoFactor()->create();
    $confirmed = ['auth.password_confirmed_at' => time()];

    $this->actingAs($user)->withSession($confirmed)->post(route('two-factor.enable'))->assertRedirect();

    expect($user->fresh()->two_factor_secret)->not->toBeNull()
        ->and($user->fresh()->two_factor_confirmed_at)->toBeNull();

    $this->actingAs($user)->withSession($confirmed)->getJson(route('security.qr-code'))
        ->assertOk()
        ->assertJsonPath('src', fn (string $src) => str_starts_with($src, 'data:image/svg+xml;base64,'));
});

it('has no QR code before 2FA is enabled', function () {
    $user = User::factory()->requiresTwoFactor()->create();

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
        ->getJson(route('security.qr-code'))->assertNotFound();

});

it('requires a recent password confirmation for the QR code', function () {
    $this->actingAs(User::factory()->requiresTwoFactor()->withTwoFactor()->create())
        ->getJson(route('security.qr-code'))->assertStatus(423);
});
