<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

function hasRememberCookie(TestResponse $response): bool
{
    return collect($response->headers->getCookies())
        ->contains(fn ($cookie): bool => str_starts_with($cookie->getName(), 'remember_web_'));
}

it('sets no remember cookie on a password login, even when asked', function () {
    $user = User::factory()->create(['username' => 'amal.test']);

    $response = $this->post(route('login.store'), ['username' => 'amal.test', 'password' => 'password', 'remember' => '1']);

    $response->assertRedirect(route('dashboard', absolute: false));
    $this->assertAuthenticatedAs($user);
    expect(hasRememberCookie($response))->toBeFalse();
});

it('sets no remember cookie on a JSON login either', function () {
    User::factory()->create(['username' => 'amal.test']);

    $response = $this->postJson(route('login.store'), ['username' => 'amal.test', 'password' => 'password', 'remember' => true]);

    expect(hasRememberCookie($response))->toBeFalse();
});

it('does not carry the remember choice into the 2FA challenge', function () {
    $user = User::factory()->requiresTwoFactor()->withTwoFactor()->create([
        'username' => 'amal.test',
        'two_factor_recovery_codes' => encrypt(json_encode(['aaaaaaaaaa-bbbbbbbbbb'])),
    ]);

    $first = $this->post(route('login.store'), ['username' => 'amal.test', 'password' => 'password', 'remember' => '1']);
    $first->assertRedirect(route('two-factor.login'));
    expect(session('login.remember'))->toBeFalse();

    $second = $this->post(route('two-factor.login.store'), ['recovery_code' => 'aaaaaaaaaa-bbbbbbbbbb', 'remember' => '1']);

    $this->assertAuthenticatedAs($user);
    expect(hasRememberCookie($first))->toBeFalse()->and(hasRememberCookie($second))->toBeFalse();
});

it('no longer renders the remember checkbox', function () {
    expect(file_get_contents(resource_path('js/pages/auth/login.tsx')))
        ->not->toContain('remember')->not->toContain('تذكّرني');
});
