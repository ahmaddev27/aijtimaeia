<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\Support\AuthorizationHelpers;

uses(RefreshDatabase::class);

beforeEach(fn () => Gate::define('only-for-the-super-admin', fn () => false));

it('lets an active super admin through every gate', function () {
    $admin = AuthorizationHelpers::superAdmin();

    expect(Gate::forUser($admin)->allows('only-for-the-super-admin'))->toBeTrue();
});

it('gives a deactivated super admin no bypass', function () {
    $admin = AuthorizationHelpers::superAdmin();
    User::query()->whereKey($admin->id)->update(['is_active' => false]); // a query update skips the last-super-admin guard

    expect(Gate::forUser($admin->fresh())->allows('only-for-the-super-admin'))->toBeFalse();
});
