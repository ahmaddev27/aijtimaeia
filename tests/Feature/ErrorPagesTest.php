<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

it('shows the 403 page in Arabic with a link back to the dashboard', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('admin.users.index'))
        ->assertForbidden()
        ->assertSee('ليست لديك صلاحية للوصول إلى هذه الصفحة.')
        ->assertSee('العودة إلى الرئيسية')
        ->assertSee(route('dashboard'), false)
        ->assertDontSee('User does not have the right permissions.');
});

it('translates every spatie authorization message', function (string $english) {
    expect(__($english))->not->toBe($english);
})->with([
    'User does not have the right permissions.',
    'User does not have the right roles.',
    'User does not have any of the necessary access rights.',
    'User is not logged in.',
]);

it('shows the login link on an error page when no user is resolved', function () {
    $this->get('/no-such-page')
        ->assertNotFound()
        ->assertSee('العودة إلى تسجيل الدخول')
        ->assertSee(route('login'), false)
        ->assertDontSee('العودة إلى الرئيسية');
});
