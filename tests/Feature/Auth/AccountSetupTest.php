<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('sends a user who must change the password to the profile page', function () {
    $user = User::factory()->mustChangePassword()->create();

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('profile.edit'));
    $this->actingAs($user)->get(route('profile.edit'))->assertOk();
});

it('sends a user who must change the password away from every other page, without a loop', function (string $route) {
    $this->actingAs(User::factory()->mustChangePassword()->create())
        ->get(route($route))
        ->assertRedirect(route('profile.edit'));
})->with(['dashboard', 'home', 'appearance.edit', 'security.edit']);

it('lets logout through for a user who must change the password', function () {
    $this->actingAs(User::factory()->mustChangePassword()->create())
        ->post(route('logout'))
        ->assertRedirect();
    $this->assertGuest();
});

it('does not redirect a user who has no pending password change', function (string $route) {
    $this->actingAs(User::factory()->create())
        ->get(route($route))
        ->assertOk();
})->with(['dashboard', 'appearance.edit', 'profile.edit', 'security.edit']);
