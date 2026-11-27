<?php

use App\Enums\AuditEvent;
use App\Models\User;
use App\Support\LoginThrottle;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

function loginAs(string $username, string $password = 'password'): TestResponse
{
    return test()->post(route('login.store'), ['username' => $username, 'password' => $password]);
}

/** @return Collection<int, Activity> */
function failedRows(): Collection
{
    return Activity::query()->where('event', AuditEvent::LoginFailed->value)->get();
}

it('records the target account id on a wrong password and never the typed text', function () {
    $user = User::factory()->create(['username' => 'amal.test']);

    loginAs('amal.test', 'typed-wrong-secret');

    $row = failedRows()->sole();
    expect($row->causer_id)->toBe($user->id)->and($row->subject_id)->toBe($user->id)
        ->and(json_encode($row->getAttributes()))->not->toContain('amal.test')->not->toContain('typed-wrong-secret');
});

it('records a failed login for an unknown username without a user id', function () {
    loginAs('nobody.here', 'typed-wrong-secret');

    $row = failedRows()->sole();
    expect($row->causer_id)->toBeNull()->and($row->subject_id)->toBeNull()
        ->and(json_encode($row->getAttributes()))->not->toContain('nobody.here')->not->toContain('typed-wrong-secret');
});

it('refuses every login from an IP after 20 failures across usernames, and audits the lockout', function () {
    User::factory()->create(['username' => 'amal.test']);

    foreach (range(1, LoginThrottle::MAX_IP_FAILURES) as $i) {
        loginAs("unknown.$i", 'wrong')->assertSessionHasErrors('username');
    }

    loginAs('amal.test')->assertSessionHasErrors('username');
    $this->assertGuest();
    expect(session('errors')->first('username'))->toContain('15 دقيقة')
        ->and(Activity::query()->where('event', AuditEvent::Lockout->value)->count())->toBe(1);
});

it('does not block an IP with 19 failures, and successful logins do not count', function () {
    User::factory()->create(['username' => 'amal.test']);

    foreach (range(1, LoginThrottle::MAX_IP_FAILURES - 1) as $i) {
        loginAs("unknown.$i", 'wrong');
    }
    foreach (range(1, 3) as $ignored) {
        loginAs('amal.test')->assertRedirect(route('dashboard', absolute: false));
        $this->post(route('logout'));
    }

    $this->assertGuest();
    loginAs('amal.test')->assertRedirect(route('dashboard', absolute: false));
});

it('lets the IP sign in again when the 15 minute window has passed', function () {
    User::factory()->create(['username' => 'amal.test']);

    foreach (range(1, LoginThrottle::MAX_IP_FAILURES) as $i) {
        loginAs("unknown.$i", 'wrong');
    }

    $this->travel(16)->minutes();

    loginAs('amal.test')->assertRedirect(route('dashboard', absolute: false));
});
