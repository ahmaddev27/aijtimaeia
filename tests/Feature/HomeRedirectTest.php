<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('sends a guest from / to the login page', function () {
    $this->get('/')->assertRedirect(route('login'));
});

it('sends a signed-in user from / straight to the dashboard', function () {
    $this->actingAs(User::factory()->create())->get('/')->assertRedirect(route('dashboard'));
});

it('keeps the home route name', function () {
    expect(route('home', absolute: false))->toBe('/');
});

it('carries no personal data in the redirect', function () {
    $user = User::factory()->create(['name' => 'اسم تجريبي']); // @fake-pii
    $response = $this->actingAs($user)->get('/');

    expect($response->getContent())->not->toContain($user->name)
        ->and((string) $response->headers->get('Location'))->not->toContain((string) $user->username);
});

it('renders the login page in Arabic RTL', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('dir="rtl"', false)
        ->assertSee('lang="ar"', false);
});

it('does not reference any external domain on the login page', function () {
    $html = $this->get(route('login'))->getContent();

    expect($html)->not->toMatch('~https?://(?!localhost|127\.0\.0\.1)~');
});
