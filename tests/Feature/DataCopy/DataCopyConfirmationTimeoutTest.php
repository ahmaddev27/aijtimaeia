<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Support\DataCopyFixtures;

uses(RefreshDatabase::class);

// The downloads ask for a password confirmation made in the last 300 seconds (like the audit wipe), not the 3 hours of
// `auth.password_timeout` that the other confirmed screens keep (#317).
beforeEach(function () {
    $this->user = DataCopyFixtures::copier();
});

it('lets the workbook download through after a confirmation made a minute ago', function () {
    DataCopyFixtures::seedRegistry();

    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time() - 60])
        ->get(route('admin.data-copy.excel'))->assertOk();
});

it('asks for the password again when the confirmation is 10 minutes old', function (string $route) {
    config(['auth.password_timeout' => 10800]);

    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time() - 600])
        ->get(route($route))->assertRedirect(route('password.confirm'));
})->with(['admin.data-copy.excel', 'admin.data-copy.sql']);

it('gives both downloads the 300 second window', function (string $route) {
    expect(Route::getRoutes()->getByName($route)->gatherMiddleware())->toContain('password.confirm:password.confirm,300');
})->with(['admin.data-copy.excel', 'admin.data-copy.sql']);
