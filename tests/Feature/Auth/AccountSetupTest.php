<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('sends a user without 2FA to the setup page from any route', function (string $route) {
    $this->actingAs(User::factory()->requiresTwoFactor()->create())
        ->get(route($route))
        ->assertRedirect(route('security.edit'));
})->with(['dashboard', 'home', 'appearance.edit', 'profile.edit']);

it('lets the setup page, the password confirmation and logout through', function () {
    $user = User::factory()->requiresTwoFactor()->create();

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))->assertOk();
    $this->actingAs($user)->get(route('password.confirm'))->assertOk();
    $this->actingAs($user)->post(route('logout'))->assertRedirect();
});

it('does not redirect a 2FA-exempt user', function () {
    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk();
});

it('does not redirect a user who has confirmed 2FA', function () {
    $this->actingAs(User::factory()->requiresTwoFactor()->withTwoFactor()->create())
        ->get(route('dashboard'))->assertOk();
});

it('sends a user who must change the password to the profile page', function () {
    $user = User::factory()->mustChangePassword()->create();

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('profile.edit'));
    $this->actingAs($user)->get(route('profile.edit'))->assertOk();
});

it('asks for the password change before 2FA setup, without a loop', function () {
    $user = User::factory()->mustChangePassword()->requiresTwoFactor()->create();

    $this->actingAs($user)->get(route('profile.edit'))->assertOk();
    $this->actingAs($user)->get(route('security.edit'))->assertRedirect(route('profile.edit'));
});
