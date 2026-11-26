<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function changePassword(User $user, array $overrides = []): TestResponse
{
    return test()->actingAs($user)->from(route('profile.edit'))->put(route('user-password.update'), [
        'current_password' => 'password',
        'password' => 'brand-new-pass1',
        'password_confirmation' => 'brand-new-pass1',
        ...$overrides,
    ]);
}

it('shows the profile page', function () {
    $this->actingAs(User::factory()->create())->get(route('profile.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/profile'));
});

it('changes the password after the current one is entered and clears the forced-change flag', function () {
    $user = User::factory()->mustChangePassword()->create();

    changePassword($user)->assertSessionHasNoErrors()->assertRedirect(route('home'))
        ->assertSessionHas('status', 'password-updated');

    expect(Hash::check('brand-new-pass1', $user->fresh()->password))->toBeTrue()
        ->and($user->fresh()->must_change_password)->toBeFalse();
});

it('rejects a wrong current password', function () {
    changePassword(User::factory()->create(), ['current_password' => 'wrong'])
        ->assertSessionHasErrors(['current_password' => 'كلمة المرور غير صحيحة.']);
});

it('rejects weak passwords with Arabic messages', function (string $password, string $message) {
    changePassword(User::factory()->create(), [
        'password' => $password,
        'password_confirmation' => $password,
    ])->assertSessionHasErrors(['password' => $message]);
})->with([
    'too short' => ['abc12345', 'يجب ألا يقل عدد أحرف حقل كلمة المرور عن 10.'],
    'no digits' => ['abcdefghijkl', 'يجب أن يحتوي حقل كلمة المرور على رقم واحد على الأقل.'],
    'no letters' => ['1234567890123', 'يجب أن يحتوي حقل كلمة المرور على حرف واحد على الأقل.'],
]);

it('rejects reusing the current password', function () {
    $user = User::factory()->create(['password' => 'current-pass12']);

    changePassword($user, [
        'current_password' => 'current-pass12',
        'password' => 'current-pass12',
        'password_confirmation' => 'current-pass12',
    ])->assertSessionHasErrors(['password' => 'يجب أن تختلف كلمة المرور الجديدة عن الحالية.']);
});

it('sends a user who must change the password to the profile with an Arabic reason', function () {
    $this->actingAs(User::factory()->mustChangePassword()->create())
        ->get(route('dashboard'))
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHas('error', 'يجب تغيير كلمة المرور أولاً لتتمكن من استخدام النظام.');
});

it('tells the profile page whether the password must be changed', function (bool $must) {
    $user = $must ? User::factory()->mustChangePassword()->create() : User::factory()->create();

    $this->actingAs($user)->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('mustChangePassword', $must));
})->with([true, false]);

it('requires authentication to change the password', function () {
    $this->put(route('user-password.update'), [])->assertRedirect(route('login'));
});
