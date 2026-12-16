<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\EncryptedStore;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    config(['session.encrypt' => true]);
});
afterEach(fn () => FakeViteManifest::remove());

it('uses the encrypted session store when session.encrypt is on', function () {
    $this->get(route('login'));

    expect(app('session.store'))->toBeInstanceOf(EncryptedStore::class);
});

it('logs in and serves an authenticated page with encrypted sessions', function () {
    User::factory()->create(['username' => 'enc.test']);

    $this->post(route('login.store'), ['username' => 'enc.test', 'password' => 'password'])
        ->assertRedirect();
    $this->assertAuthenticated();
    $this->get(route('dashboard'))->assertOk();
});
