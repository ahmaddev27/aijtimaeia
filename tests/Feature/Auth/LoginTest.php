<?php

use App\Enums\AuditEvent;
use App\Models\User;
use App\Services\PasswordService;
use App\Services\UserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

function attemptLogin(string $username, string $password = 'password'): TestResponse
{
    return test()->post(route('login.store'), ['username' => $username, 'password' => $password]);
}

it('renders the login page', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/login'));
});

it('logs in with username and password', function () {
    $user = User::factory()->create(['username' => 'amal.test']);

    attemptLogin('amal.test')->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});

it('rejects a wrong password with an Arabic message', function () {
    User::factory()->create(['username' => 'amal.test']);

    attemptLogin('amal.test', 'wrong-password')
        ->assertSessionHasErrors(['username' => trans('auth.failed')]);

    $this->assertGuest();
});

it('does not log in a deactivated user, even with the right password', function () {
    User::factory()->inactive()->create(['username' => 'amal.test']);

    attemptLogin('amal.test')->assertSessionHasErrors('username');

    $this->assertGuest();
});

it('logs out a user who is deactivated during the session', function () {
    $user = User::factory()->create();

    $this->actingAs($user);
    $user->update(['is_active' => false]);

    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('rejects the sixth attempt with the wait time, even with the right password', function () {
    User::factory()->create(['username' => 'amal.test']);

    foreach (range(1, 5) as $ignored) {
        attemptLogin('amal.test', 'wrong-password')->assertSessionHasErrors('username');
    }

    $response = attemptLogin('amal.test');

    $response->assertSessionHasErrors('username');
    expect(session('errors')->first('username'))->toContain('15 دقيقة');
    $this->assertGuest();
});

it('allows login again after the lock expires', function () {
    User::factory()->create(['username' => 'amal.test']);

    foreach (range(1, 5) as $ignored) {
        attemptLogin('amal.test', 'wrong-password');
    }

    $this->travel(16)->minutes();

    attemptLogin('amal.test')->assertRedirect(route('dashboard', absolute: false));
    $this->assertAuthenticated();
});

it('locks per username and IP, not globally', function () {
    User::factory()->create(['username' => 'amal.test']);
    User::factory()->create(['username' => 'omar.test']);

    foreach (range(1, 5) as $ignored) {
        attemptLogin('amal.test', 'wrong-password');
    }

    attemptLogin('omar.test')->assertRedirect(route('dashboard', absolute: false));
});

it('returns 404 for removed public routes', function (string $method, string $uri) {
    $this->call($method, $uri)->assertNotFound();
})->with([
    ['GET', '/register'],
    ['POST', '/register'],
    ['GET', '/forgot-password'],
    ['POST', '/forgot-password'],
    ['GET', '/reset-password/some-token'],
    ['POST', '/reset-password'],
    ['GET', '/email/verify'],
]);

it('keeps the lock for 15 minutes from the fifth failure, not the first', function () {
    User::factory()->create(['username' => 'amal.test']);

    attemptLogin('amal.test', 'wrong-password');
    $this->travel(14)->minutes();

    foreach (range(1, 4) as $ignored) {
        attemptLogin('amal.test', 'wrong-password');
    }

    $this->travel(10)->minutes();
    attemptLogin('amal.test')->assertSessionHasErrors('username');
    $this->assertGuest();

    $this->travel(6)->minutes();
    attemptLogin('amal.test')->assertRedirect(route('dashboard', absolute: false));
});

it('lets a temporary password in during its hours and refuses it after', function () {
    config(['auth.temporary_password_hours' => 72]);
    User::factory()->mustChangePassword()->create(['username' => 'amal.test', 'temporary_password_set_at' => now()->subHours(71)]);

    attemptLogin('amal.test')->assertRedirect();
    $this->assertAuthenticated();
    auth()->logout();

    $this->travel(2)->hours();
    attemptLogin('amal.test')->assertSessionHasErrors(['username' => trans('auth.temporary_password_expired')]);
    $this->assertGuest();
});

it('audits an expired temporary password by internal id only', function () {
    $user = User::factory()->mustChangePassword()->create(['username' => 'amal.test', 'temporary_password_set_at' => now()->subHours(73)]);

    attemptLogin('amal.test')->assertSessionHasErrors('username');

    $entry = Activity::query()->where('event', AuditEvent::LoginFailed->value)->sole();
    expect($entry->subject_id)->toBe($user->id)
        ->and($entry->properties['method'])->toBe('temporary_password_expired')
        ->and(json_encode($entry->properties))->not->toContain('amal.test');
});

it('does not tell a wrong password that the temporary one expired', function () {
    User::factory()->mustChangePassword()->create(['username' => 'amal.test', 'temporary_password_set_at' => now()->subHours(100)]);

    attemptLogin('amal.test', 'wrong-password')->assertSessionHasErrors(['username' => trans('auth.failed')]);
});

it('starts the window again on a reset and ends it when the user changes the password', function () {
    $user = User::factory()->mustChangePassword()->create(['temporary_password_set_at' => now()->subHours(100)]);

    $password = app(UserService::class)->resetPassword($user);
    expect($user->fresh()->temporary_password_set_at->isToday())->toBeTrue();

    app(PasswordService::class)->change($user, $password.'-new');
    expect($user->fresh()->temporary_password_set_at)->toBeNull();
});
