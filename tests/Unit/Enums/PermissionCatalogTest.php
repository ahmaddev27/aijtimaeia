<?php

use App\Enums\Permission;
use App\Enums\PermissionGroup;
use App\Enums\RoleName;

it('holds the 53 permissions of the SRS catalog with unique keys', function () {
    expect(Permission::cases())->toHaveCount(53)
        ->and(array_unique(Permission::values()))->toHaveCount(53);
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
    [PermissionGroup::Persons, 8],
    [PermissionGroup::CaseStudies, 9],
    [PermissionGroup::Disbursements, 4],
    [PermissionGroup::ExternalCases, 8],
    [PermissionGroup::MemberRequests, 10],
    [PermissionGroup::Martyrs, 3],
    [PermissionGroup::Reports, 2],
    [PermissionGroup::Administration, 9],
]);

it('keeps the keys in the group.action form', function () {
    foreach (Permission::values() as $key) {
        expect($key)->toMatch('/^[a-z_]+\.[a-z_]+$/');
    }
});

it('has six template roles besides the super admin', function () {
    expect(RoleName::templates())->toHaveCount(6)
        ->and(RoleName::templates())->not->toContain(RoleName::SuperAdmin);
});

it('gives every role an Arabic label', function () {
    foreach (RoleName::cases() as $role) {
        expect($role->label())->toMatch('/\p{Arabic}/u');
    }
});

it('defaults the system manager to the whole catalog but the import, and the super admin to nothing', function () {
    $withoutImport = array_values(array_diff(Permission::values(), ['case_studies.import']));

    expect(RoleName::SystemManager->defaultPermissions())->toBe($withoutImport)
        ->and(RoleName::SuperAdmin->defaultPermissions())->toBe([]);
});

it('gives the case-study import to no template role, so only the super admin holds it by default', function () {
    foreach (RoleName::templates() as $role) {
        expect($role->defaultPermissions())->not->toContain('case_studies.import');
    }

    expect(Permission::CaseStudiesImport->label())->toBe('استيراد دراسات الحالة')
        ->and(Permission::CaseStudiesImport->group())->toBe(PermissionGroup::CaseStudies);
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

it('holds the eight external-cases permissions in their own group', function () {
    expect(array_map(fn (Permission $p): string => $p->value, Permission::inGroup(PermissionGroup::ExternalCases)))->toBe([
        'external_cases.view', 'external_cases.all_governorates', 'external_cases.create', 'external_cases.update',
        'external_cases.delete', 'external_cases.batch', 'external_cases.print',
        'external_cases.export',
    ])->and(PermissionGroup::ExternalCases->label())->toBe('حالات إنسانية');
});

it('gives the external-cases permissions to the system manager only', function () {
    foreach (RoleName::templates() as $role) {
        $held = array_filter($role->defaultPermissions(), fn (string $key): bool => str_starts_with($key, 'external_cases.'));

        expect($held === [])->toBe($role !== RoleName::SystemManager);
    }
});

it('holds the member-requests permissions in their own group and gives them to the system manager and the governorate staff only', function () {
    expect(array_map(fn (Permission $p): string => $p->value, Permission::inGroup(PermissionGroup::MemberRequests)))->toBe([
        'member_requests.view', 'member_requests.all_governorates', 'member_requests.review',
        'member_requests.toggle_intake', 'member_requests.send_letter', 'member_requests.add', 'governorate_letters.view', 'governorate_letters.print',
        'intake_tickets.manage', 'intake_tickets.set_quota',
    ])->and(PermissionGroup::MemberRequests->label())->toBe('طلبات الأعضاء');

    foreach (RoleName::templates() as $role) {
        $held = array_filter($role->defaultPermissions(), fn (string $key): bool => str_starts_with($key, 'member_requests.') || str_starts_with($key, 'intake_tickets.') || str_starts_with($key, 'governorate_letters.'));

        expect($held === [])->toBe(! in_array($role, [RoleName::SystemManager, RoleName::GovernorateStaff], true));
    }
});

it('gives the martyr permissions to the system manager only', function () {
    foreach (RoleName::templates() as $role) {
        $held = array_values(array_filter($role->defaultPermissions(), fn (string $key): bool => str_starts_with($key, 'martyrs.')));

        expect($held)->toBe($role === RoleName::SystemManager ? ['martyrs.view', 'martyrs.manage', 'martyrs.export'] : []);
    }
});
