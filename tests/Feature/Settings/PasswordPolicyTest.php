<?php

use App\Models\User;
use App\Support\PasswordPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rules\Password;

uses(RefreshDatabase::class);

/** The HIBP range answer that lists the given password as leaked (only the 5-character prefix is ever sent). */
function fakeLeakedPassword(string $password): void
{
    $hash = strtoupper(sha1($password));

    Http::fake(['api.pwnedpasswords.com/*' => Http::response(substr($hash, 5).':3', 200)]);
}

/** @return array<string, list<string>> */
function passwordErrors(string $password): array
{
    return validator(['password' => $password], ['password' => Password::default()], [], ['password' => 'كلمة المرور'])
        ->errors()->toArray();
}

it('makes the one policy the application default', function () {
    expect(PasswordPolicy::MIN)->toBe(10)
        ->and(PasswordPolicy::MAX)->toBe(128)
        ->and(passwordErrors('abc12345'))->toHaveKey('password')
        ->and(passwordErrors('abcdefghijkl'))->toHaveKey('password')
        ->and(passwordErrors('1234567890123'))->toHaveKey('password')
        ->and(passwordErrors('fresh-pass-0012'))->toBe([]);
});

it('accepts 128 characters and refuses 129', function () {
    expect(passwordErrors(str_repeat('a', 127).'1'))->toBe([])
        ->and(passwordErrors(str_repeat('a', 128).'1'))->toHaveKey('password');
});

it('refuses a password found in a leak, with the Arabic message', function () {
    config(['auth.password_breach_check' => true]);
    fakeLeakedPassword('leaked-pass-0012');

    expect(passwordErrors('leaked-pass-0012')['password'])
        ->toBe(['ظهرت قيمة كلمة المرور المدخلة في تسريب بيانات. يرجى اختيار قيمة أخرى.']);
});

it('accepts a password the leak list does not hold', function () {
    config(['auth.password_breach_check' => true]);
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('0000000000000000000000000000000000A:1', 200)]);

    expect(passwordErrors('not-leaked-pass-0012'))->toBe([]);
});

it('never calls the leak service while the check is off', function () {
    config(['auth.password_breach_check' => false]);
    Http::fake();

    passwordErrors('fresh-pass-0012');

    Http::assertNothingSent();
});

it('applies the same policy when a user changes the own password', function () {
    config(['auth.password_breach_check' => true]);
    fakeLeakedPassword('leaked-pass-0012');
    $user = User::factory()->mustChangePassword()->create();

    $this->actingAs($user)->from(route('profile.edit'))->put(route('user-password.update'), [
        'current_password' => 'password',
        'password' => 'leaked-pass-0012',
        'password_confirmation' => 'leaked-pass-0012',
    ])->assertSessionHasErrors('password');

    expect($user->fresh()->must_change_password)->toBeTrue();
});

it('refuses 129 characters when a user changes the own password', function () {
    $long = str_repeat('a', 128).'1';

    $this->actingAs(User::factory()->create())->from(route('profile.edit'))->put(route('user-password.update'), [
        'current_password' => 'password',
        'password' => $long,
        'password_confirmation' => $long,
    ])->assertSessionHasErrors('password');
});
