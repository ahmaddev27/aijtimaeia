<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\DataCopyFixtures;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

it('shows the page to a user with the permission, with no password confirmation needed', function () {
    $this->actingAs(DataCopyFixtures::copier())->get(route('admin.data-copy.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/data-copy/index'));
});

it('answers 403 to a user without the permission', function () {
    $this->actingAs(User::factory()->create())->get(route('admin.data-copy.index'))->assertForbidden();
});

it('sends a guest to the login page', function () {
    $this->get(route('admin.data-copy.index'))->assertRedirect(route('login'));
});
