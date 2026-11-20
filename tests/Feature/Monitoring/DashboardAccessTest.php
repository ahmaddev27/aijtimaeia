<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;

uses(RefreshDatabase::class);

it('forbids a signed-in user without the super-admin role from the dashboards', function (string $path) {
    $this->actingAs(User::factory()->create())
        ->get($path)
        ->assertForbidden();
})->with(['/horizon', '/pulse']);

it('redirects guests to the login page', function (string $path) {
    $this->get($path)->assertRedirect(route('login'));
})->with(['/horizon', '/pulse']);

it('opens the dashboards once a Gate::before grant exists, as the super-admin role will provide', function (string $path) {
    Gate::before(fn () => true);

    $this->actingAs(User::factory()->create())->get($path)->assertOk();
})->with(['/horizon', '/pulse']);
