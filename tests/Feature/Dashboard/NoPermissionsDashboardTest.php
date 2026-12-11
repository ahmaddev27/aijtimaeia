<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

it('opens for an account with no permission, with nothing but an empty permission list to show the notice from', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('dashboard')
        ->where('auth.permissions', [])
        ->where('stats', null)
        ->where('recent_pending', null)
        ->where('shortcuts', []));
});
