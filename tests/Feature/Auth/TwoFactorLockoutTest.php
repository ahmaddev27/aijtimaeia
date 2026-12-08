<?php

use App\Enums\AuditEvent;
use App\Models\User;
use App\Support\TwoFactorThrottle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->requiresTwoFactor()->withTwoFactor()->create([
        'username' => 'amal.test',
        // The factory's placeholder secret is too short for a real TOTP check, which these tests reach.
        'two_factor_secret' => encrypt(app(TwoFactorAuthenticationProvider::class)->generateSecretKey()),
        'two_factor_recovery_codes' => encrypt(json_encode(['aaaaaaaaaa-bbbbbbbbbb'])),
    ]);
});

function startChallenge(): void
{
    test()->post(route('login.store'), ['username' => 'amal.test', 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));
}

/** Wrong answers a minute apart, so only the lock (not Fortify's 5 a minute brake) can stop them. */
function failChallenge(int $times, string $field = 'code', string $value = '000000'): void
{
    foreach (range(1, $times) as $ignored) {
        test()->travel(20)->seconds();
        test()->post(route('two-factor.login.store'), [$field => $value])->assertSessionHasErrors();
    }
}

function lockouts(): int
{
    return Activity::query()->where('event', AuditEvent::Lockout->value)->count();
}

it('locks the challenge for 15 minutes after 5 wrong codes and audits the lockout with ids only', function () {
    startChallenge();
    failChallenge(TwoFactorThrottle::MAX_ATTEMPTS);

    $this->post(route('two-factor.login.store'), ['recovery_code' => 'aaaaaaaaaa-bbbbbbbbbb'])
        ->assertRedirect(route('two-factor.login'))
        ->assertSessionHasErrors('code');
    expect(session('errors')->first('code'))->toContain('دقيقة');
    $this->assertGuest();

    $row = Activity::query()->where('event', AuditEvent::Lockout->value)->sole();
    expect($row->causer_id)->toBe($this->user->id)
        ->and(json_encode($row->getAttributes()))->not->toContain('amal.test')->not->toContain('aaaaaaaaaa');
});

it('counts wrong recovery codes like wrong authenticator codes', function () {
    startChallenge();
    failChallenge(TwoFactorThrottle::MAX_ATTEMPTS, 'recovery_code', 'zzzzzzzzzz-zzzzzzzzzz');

    expect(lockouts())->toBe(1);
});

it('does not lock after 4 failures and a correct recovery code still signs in', function () {
    startChallenge();
    failChallenge(TwoFactorThrottle::MAX_ATTEMPTS - 1);

    $this->post(route('two-factor.login.store'), ['recovery_code' => 'aaaaaaaaaa-bbbbbbbbbb'])
        ->assertRedirect(route('dashboard', absolute: false));
    $this->assertAuthenticatedAs($this->user);
    expect(lockouts())->toBe(0);
});

it('opens the challenge again after 15 minutes', function () {
    startChallenge();
    failChallenge(TwoFactorThrottle::MAX_ATTEMPTS);

    $this->travel(16)->minutes();

    $this->post(route('two-factor.login.store'), ['recovery_code' => 'aaaaaaaaaa-bbbbbbbbbb'])
        ->assertRedirect(route('dashboard', absolute: false));
});

it('keeps the lock across a new password step', function () {
    startChallenge();
    failChallenge(TwoFactorThrottle::MAX_ATTEMPTS);

    startChallenge();
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'aaaaaaaaaa-bbbbbbbbbb'])
        ->assertSessionHasErrors('code');
    $this->assertGuest();
});

it('caps failures per hour across lock cycles', function () {
    startChallenge();

    foreach (range(1, 2) as $ignored) {
        failChallenge(TwoFactorThrottle::MAX_ATTEMPTS);
        $this->travel(16)->minutes();
    }
    // 10 failures within the hour: the cap holds the challenge shut although the 15 minute lock has passed.
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'aaaaaaaaaa-bbbbbbbbbb'])
        ->assertSessionHasErrors('code');
    $this->assertGuest();

    $this->travel(61)->minutes();
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'aaaaaaaaaa-bbbbbbbbbb'])
        ->assertRedirect(route('dashboard', absolute: false));
});
