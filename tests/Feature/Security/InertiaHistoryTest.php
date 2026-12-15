<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function inertiaPage(string $route): array
{
    return test()->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
    ])->get(route($route))->assertOk()->json();
}

it('encrypts the history of every page a signed-in user opens', function () {
    $this->actingAs(User::factory()->create());

    expect(inertiaPage('dashboard')['encryptHistory'])->toBeTrue();
});

it('does not encrypt the history of the login page', function () {
    // Inertia 3 leaves the key out when it is false.
    expect(inertiaPage('login'))->not->toHaveKey('encryptHistory');
});

it('marks the history for clearing when the user logs out', function () {
    $this->actingAs(User::factory()->create())->post(route('logout'))->assertRedirect();

    expect(session('inertia.clear_history'))->toBeTrue();
});

it('sends the clear-history flag with the page shown after logout', function () {
    $this->actingAs(User::factory()->create())->post(route('logout'));

    expect(inertiaPage('login')['clearHistory'])->toBeTrue();
});
