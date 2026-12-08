<?php

use App\Enums\AuditEvent;
use App\Models\User;
use App\Support\LoginThrottle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/** One failed login for $username from a distinct address, so neither the username+IP nor the IP counter can lock. */
function failFromAddress(string $username, int $n): void
{
    test()->withServerVariables(['REMOTE_ADDR' => '10.'.intdiv($n, 250).'.'.($n % 250).'.9'])
        ->post(route('login.store'), ['username' => $username, 'password' => 'wrong']);
}

it('locks a username for 15 minutes after 30 failures across addresses, even for the right password', function () {
    User::factory()->create(['username' => 'amal.test']);

    foreach (range(1, LoginThrottle::MAX_USERNAME_FAILURES) as $n) {
        failFromAddress('amal.test', $n);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.200.1.1'])
        ->post(route('login.store'), ['username' => 'amal.test', 'password' => 'password'])
        ->assertSessionHasErrors('username');
    $this->assertGuest();
    expect(session('errors')->first('username'))->toContain('15 دقيقة');
});

it('does not lock at 29 failures, and the lock ignores the case of the typed username', function () {
    User::factory()->create(['username' => 'amal.test']);

    foreach (range(1, LoginThrottle::MAX_USERNAME_FAILURES - 1) as $n) {
        failFromAddress('amal.test', $n);
    }
    $this->withServerVariables(['REMOTE_ADDR' => '10.200.1.1'])
        ->post(route('login.store'), ['username' => 'amal.test', 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));

    $this->post(route('logout'));
    failFromAddress('AMAL.test', 90);
    $this->withServerVariables(['REMOTE_ADDR' => '10.200.1.2'])
        ->post(route('login.store'), ['username' => 'Amal.Test', 'password' => 'password'])
        ->assertSessionHasErrors('username');
});

it('opens the username again after 15 minutes and leaves other usernames alone', function () {
    User::factory()->create(['username' => 'amal.test']);
    User::factory()->create(['username' => 'other.user']);

    foreach (range(1, LoginThrottle::MAX_USERNAME_FAILURES) as $n) {
        failFromAddress('amal.test', $n);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.200.1.3'])
        ->post(route('login.store'), ['username' => 'other.user', 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));
    $this->post(route('logout'));

    $this->travel(16)->minutes();

    $this->withServerVariables(['REMOTE_ADDR' => '10.200.1.4'])
        ->post(route('login.store'), ['username' => 'amal.test', 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));
});

it('audits the username lockout without the typed text', function () {
    User::factory()->create(['username' => 'amal.test']);

    foreach (range(1, LoginThrottle::MAX_USERNAME_FAILURES) as $n) {
        failFromAddress('amal.test', $n);
    }
    failFromAddress('amal.test', 99);

    $rows = Activity::query()->where('event', AuditEvent::Lockout->value)->get();
    expect($rows)->toHaveCount(1)
        ->and(json_encode($rows->first()->getAttributes()))->not->toContain('amal.test');
});
