<?php

use App\Enums\RoleName;
use App\Exceptions\LastSuperAdminException;
use App\Models\User;
use App\Services\SuperAdminService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AuthorizationHelpers;

uses(RefreshDatabase::class);

it('refuses to deactivate the last active super admin', function () {
    $admin = AuthorizationHelpers::superAdmin();

    expect(fn () => app(SuperAdminService::class)->deactivate($admin))->toThrow(LastSuperAdminException::class)
        ->and($admin->fresh()->is_active)->toBeTrue();
});

it('refuses to revoke the super admin role from the last one', function () {
    $admin = AuthorizationHelpers::superAdmin();

    expect(fn () => app(SuperAdminService::class)->revokeSuperAdmin($admin))->toThrow(LastSuperAdminException::class)
        ->and($admin->fresh()->hasRole(RoleName::SuperAdmin->value))->toBeTrue();
});

it('blocks a direct is_active update and a delete of the last super admin', function () {
    $admin = AuthorizationHelpers::superAdmin();

    expect(fn () => $admin->update(['is_active' => false]))->toThrow(LastSuperAdminException::class)
        ->and(fn () => $admin->delete())->toThrow(LastSuperAdminException::class);
});

it('allows it while another active super admin remains', function () {
    $first = AuthorizationHelpers::superAdmin();
    $second = AuthorizationHelpers::superAdmin();

    app(SuperAdminService::class)->deactivate($first);
    expect($first->fresh()->is_active)->toBeFalse();

    expect(fn () => app(SuperAdminService::class)->revokeSuperAdmin($second))
        ->toThrow(LastSuperAdminException::class);
});

it('does not count an inactive super admin as a remaining one', function () {
    $active = AuthorizationHelpers::superAdmin();
    $inactive = AuthorizationHelpers::superAdmin();
    $inactive->forceFill(['is_active' => false])->saveQuietly();

    expect(fn () => app(SuperAdminService::class)->deactivate($active))->toThrow(LastSuperAdminException::class);
});

it('does not restrict ordinary users', function () {
    AuthorizationHelpers::superAdmin();
    $user = User::factory()->create();

    app(SuperAdminService::class)->deactivate($user);
    $user->delete();

    expect($user->fresh()->trashed())->toBeTrue()
        ->and(User::withTrashed()->find($user->id)->is_active)->toBeFalse();
});
