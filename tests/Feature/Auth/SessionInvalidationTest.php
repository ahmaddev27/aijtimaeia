<?php

use App\Models\User;
use App\Services\UserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

// The key AuthenticateSession keeps the password hash under for the default guard.
const SESSION_HASH_KEY = 'password_hash_web';

function newPasswordBody(): array
{
    return [
        'current_password' => 'password',
        'password' => 'brand-new-pass1',
        'password_confirmation' => 'brand-new-pass1',
    ];
}

it('ends an existing session of a user whose password an admin reset', function () {
    $target = User::factory()->create();
    $hashInTheOldSession = $target->password;

    app(UserService::class)->resetPassword($target);

    $this->actingAs($target->fresh())->withSession([SESSION_HASH_KEY => $hashInTheOldSession])
        ->get(route('profile.edit'))
        ->assertRedirect(route('login'));
    $this->assertGuest();
});

it('keeps a session whose stored hash is still the current one', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->withSession([SESSION_HASH_KEY => $user->password])
        ->get(route('profile.edit'))->assertOk();
});

it('keeps the session that changed the password and stores the new hash in it', function () {
    $user = User::factory()->create();
    $oldHash = $user->password;

    $response = $this->actingAs($user)->withSession([SESSION_HASH_KEY => $oldHash])
        ->from(route('profile.edit'))
        ->put(route('user-password.update'), newPasswordBody());

    $response->assertSessionHasNoErrors()->assertRedirect(route('home'));
    $stored = session(SESSION_HASH_KEY);
    expect($stored)->not->toBe($oldHash)
        ->and($stored)->toBe(Auth::guard()->hashPasswordForCookie($user->fresh()->password));

    // The same session, with the hash it now holds, is still logged in; another one with the old hash is not.
    $this->actingAs($user->fresh())->withSession([SESSION_HASH_KEY => $stored])
        ->get(route('profile.edit'))->assertOk();
    $this->actingAs($user->fresh())->withSession([SESSION_HASH_KEY => $oldHash])
        ->get(route('profile.edit'))->assertRedirect(route('login'));
});

it('lets the forced first password change finish and then use the app', function () {
    $user = User::factory()->mustChangePassword()->create();

    $this->actingAs($user)->withSession([SESSION_HASH_KEY => $user->password])
        ->from(route('profile.edit'))
        ->put(route('user-password.update'), newPasswordBody())
        ->assertRedirect(route('home'));

    $stored = session(SESSION_HASH_KEY);
    $fresh = $user->fresh();
    expect($fresh->must_change_password)->toBeFalse();

    $this->actingAs($fresh)->withSession([SESSION_HASH_KEY => $stored])
        ->get(route('appearance.edit'))->assertOk();
});
