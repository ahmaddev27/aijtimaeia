<?php

use App\Enums\Permission;
use App\Enums\PermissionGroup;
use App\Enums\RoleName;

it('holds the 24 permissions of the SRS catalog with unique keys', function () {
    expect(Permission::cases())->toHaveCount(24)
        ->and(array_unique(Permission::values()))->toHaveCount(24);
});

it('gives every permission an Arabic label and a group', function () {
    foreach (Permission::cases() as $permission) {
        expect($permission->label())->toMatch('/\p{Arabic}/u')
            ->and($permission->group())->toBeInstanceOf(PermissionGroup::class);
    }
});

it('groups the catalog as the SRS does', function (PermissionGroup $group, int $count) {
    expect(Permission::inGroup($group))->toHaveCount($count);
})->with([
    [PermissionGroup::Persons, 6],
    [PermissionGroup::CaseStudies, 6],
    [PermissionGroup::Disbursements, 4],
    [PermissionGroup::Reports, 2],
    [PermissionGroup::Administration, 6],
]);

it('keeps the keys in the group.action form', function () {
    foreach (Permission::values() as $key) {
        expect($key)->toMatch('/^[a-z_]+\.[a-z_]+$/');
    }
});

it('has five template roles besides the super admin', function () {
    expect(RoleName::templates())->toHaveCount(5)
        ->and(RoleName::templates())->not->toContain(RoleName::SuperAdmin);
});

it('gives every role an Arabic label', function () {
    foreach (RoleName::cases() as $role) {
        expect($role->label())->toMatch('/\p{Arabic}/u');
    }
});

it('defaults the system manager to the whole catalog and the super admin to nothing', function () {
    expect(RoleName::SystemManager->defaultPermissions())->toBe(Permission::values())
        ->and(RoleName::SuperAdmin->defaultPermissions())->toBe([]);
});

it('limits the disbursement approver as the SRS says', function () {
    expect(RoleName::DisbursementApprover->defaultPermissions())
        ->toContain('disbursements.approve', 'disbursements.reject', 'case_studies.export')
        ->not->toContain('disbursements.revert', 'persons.create');
});

it('only ever references catalog permissions in role defaults', function () {
    foreach (RoleName::cases() as $role) {
        expect(array_diff($role->defaultPermissions(), Permission::values()))->toBe([]);
    }
});
