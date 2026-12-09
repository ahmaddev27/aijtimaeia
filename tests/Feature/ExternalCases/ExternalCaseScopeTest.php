<?php

use App\Enums\ExternalCaseStatus;
use App\Enums\RoleName;
use App\Models\ExternalCase;
use App\Models\Governorate;
use App\Models\User;
use App\Repositories\Contracts\ExternalCaseRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/** @param list<string> $permissions */
function sectionUser(array $permissions, ?Governorate $governorate = null): User
{
    foreach ($permissions as $name) {
        Permission::findOrCreate($name, 'web');
    }
    $role = Role::findOrCreate('section_'.md5(implode(',', $permissions)), 'web')->syncPermissions($permissions);

    return User::factory()->create(['governorate_id' => $governorate?->id])->assignRole($role);
}

function caseIn(Governorate $governorate, ExternalCaseStatus $status = ExternalCaseStatus::PendingGovernorate): ExternalCase
{
    return ExternalCase::factory()->status($status)->create(['governorate_id' => $governorate->id]);
}

function visibleIds(User $user): array
{
    return app(ExternalCaseRepository::class)->visibleTo($user)->orderBy('id')->pluck('id')->all();
}

beforeEach(function () {
    $this->alpha = Governorate::factory()->create();
    $this->north = Governorate::factory()->create();
    $this->alphaCase = caseIn($this->alpha);
    $this->northCase = caseIn($this->north);
});

it('shows every governorate to a holder of all_governorates', function () {
    $user = sectionUser(['external_cases.view', 'external_cases.all_governorates'], $this->alpha);

    expect(visibleIds($user))->toBe([$this->alphaCase->id, $this->northCase->id]);
});

it('shows a holder of all_governorates everything even with no governorate of their own', function () {
    $user = sectionUser(['external_cases.view', 'external_cases.all_governorates']);

    expect(visibleIds($user))->toBe([$this->alphaCase->id, $this->northCase->id]);
});

it('shows a scoped user only the cases of their governorate', function () {
    $user = sectionUser(['external_cases.view'], $this->alpha);

    expect(visibleIds($user))->toBe([$this->alphaCase->id]);
});

it('shows a user with no governorate nothing at all', function () {
    $user = sectionUser(['external_cases.view']);

    expect(visibleIds($user))->toBe([])
        ->and(app(ExternalCaseRepository::class)->visibleTo($user)->count())->toBe(0);
});

it('shows the super admin everything', function () {
    $super = User::factory()->create()->assignRole(Role::findOrCreate(RoleName::SuperAdmin->value, 'web'));

    expect(visibleIds($super))->toBe([$this->alphaCase->id, $this->northCase->id]);
});

it('lets a scoped user view their own governorate and refuses another with 403 semantics', function () {
    $user = sectionUser(['external_cases.view'], $this->alpha);

    expect(Gate::forUser($user)->allows('view', $this->alphaCase))->toBeTrue()
        ->and(Gate::forUser($user)->allows('view', $this->northCase))->toBeFalse()
        ->and(Gate::forUser($user)->inspect('view', $this->northCase)->denied())->toBeTrue();
});

it('lets all_governorates view a case of any governorate', function () {
    $user = sectionUser(['external_cases.view', 'external_cases.all_governorates'], $this->alpha);

    expect(Gate::forUser($user)->allows('view', $this->northCase))->toBeTrue();
});

it('refuses a user with no governorate every ability on a case', function (string $ability) {
    $user = sectionUser([
        'external_cases.view', 'external_cases.update', 'external_cases.delete', 'external_cases.review',
        'external_cases.print',
    ]);

    expect(Gate::forUser($user)->allows($ability, $this->alphaCase))->toBeFalse();
})->with(['view', 'update', 'delete', 'review', 'print']);

it('refuses a user with no governorate to create or export, and allows the list page to open empty', function () {
    $user = sectionUser(['external_cases.view', 'external_cases.create', 'external_cases.export']);

    expect(Gate::forUser($user)->allows('create', ExternalCase::class))->toBeFalse()
        ->and(Gate::forUser($user)->allows('export', ExternalCase::class))->toBeFalse()
        ->and(Gate::forUser($user)->allows('viewAny', ExternalCase::class))->toBeTrue();
});

it('allows a scoped user with the permission to create and export', function () {
    $user = sectionUser(['external_cases.create', 'external_cases.export'], $this->alpha);

    expect(Gate::forUser($user)->allows('create', ExternalCase::class))->toBeTrue()
        ->and(Gate::forUser($user)->allows('export', ExternalCase::class))->toBeTrue();
});

it('needs the permission as well as the governorate', function (string $ability) {
    $user = sectionUser(['external_cases.view'], $this->alpha);

    expect(Gate::forUser($user)->allows($ability, $this->alphaCase))->toBeFalse();
})->with(['update', 'delete', 'review', 'print']);

it('grants each ability with its own permission inside the governorate', function (string $ability, string $permission) {
    $user = sectionUser([$permission], $this->alpha);

    expect(Gate::forUser($user)->allows($ability, $this->alphaCase))->toBeTrue()
        ->and(Gate::forUser($user)->allows($ability, $this->northCase))->toBeFalse();
})->with([
    ['update', 'external_cases.update'],
    ['delete', 'external_cases.delete'],
    ['review', 'external_cases.review'],
    ['print', 'external_cases.print'],
]);

it('allows an update only while the request waits for the governorate', function (ExternalCaseStatus $status, bool $allowed) {
    $user = sectionUser(['external_cases.update'], $this->alpha);

    expect(Gate::forUser($user)->allows('update', caseIn($this->alpha, $status)))->toBe($allowed);
})->with([
    [ExternalCaseStatus::PendingGovernorate, true],
    [ExternalCaseStatus::GovernorateApproved, false],
    [ExternalCaseStatus::GovernorateDeclined, false],
    [ExternalCaseStatus::InBatch, false],
    [ExternalCaseStatus::Disbursed, false],
    [ExternalCaseStatus::Rejected, false],
]);

it('lets the super admin pass the gate, even on a non-pending request of another governorate', function () {
    $super = User::factory()->create()->assignRole(Role::findOrCreate(RoleName::SuperAdmin->value, 'web'));
    $approved = caseIn($this->north, ExternalCaseStatus::GovernorateApproved);

    expect(Gate::forUser($super)->allows('view', $approved))->toBeTrue()
        ->and(Gate::forUser($super)->allows('create', ExternalCase::class))->toBeTrue();
});

it('refuses a deactivated super admin', function () {
    $super = User::factory()->inactive()->create()->assignRole(Role::findOrCreate(RoleName::SuperAdmin->value, 'web'));

    expect(Gate::forUser($super)->allows('view', $this->alphaCase))->toBeFalse();
});

it('does not read the governorate relation: no lazy loading is needed to decide', function () {
    $user = sectionUser(['external_cases.view'], $this->alpha);
    $case = ExternalCase::query()->select(['id', 'governorate_id', 'status'])->findOrFail($this->alphaCase->id);

    expect(Gate::forUser($user)->allows('view', $case))->toBeTrue();
});
