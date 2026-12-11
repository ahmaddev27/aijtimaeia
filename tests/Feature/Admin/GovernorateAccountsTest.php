<?php

use App\Enums\AccountType;
use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\RoleName;
use App\Models\Governorate;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\FakeViteManifest;
use Tests\Support\GovernorateTestKit as Kit;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    IntakeTestKit::useKey();
});
afterEach(fn () => FakeViteManifest::remove());

function accountAudit(User $user, AuditEvent $event): int
{
    return Activity::query()->where('log_name', AuditLogName::User->value)
        ->where('event', $event->value)->where('subject_id', $user->id)->count();
}

it('lists a row for every active governorate with its account state', function () {
    $none = Governorate::factory()->create();
    $with = Governorate::factory()->create();
    $off = Governorate::factory()->create();
    Governorate::factory()->create(['is_active' => false]);
    $active = Kit::account($with, ['username' => 'gov.active.fake']);
    Kit::account($off, ['is_active' => false]);

    $this->actingAs(Kit::manager())->get(route('admin.governorate-accounts.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/governorate-accounts/index')
            ->has('rows', 3)
            ->where('can_create', true)
            ->where('rows', fn ($rows) => collect($rows)->pluck('status', 'governorate_id')->sortKeys()->all() === [
                $none->id => 'none', $with->id => 'active', $off->id => 'inactive',
            ])
            ->where('rows', fn ($rows) => collect($rows)->firstWhere('governorate_id', $with->id)['account']['id'] === $active->id));
});

it('sends the last login of each governorate account, empty when it never signed in', function () {
    $this->freezeTime();
    $seen = Governorate::factory()->create();
    $fresh = Governorate::factory()->create();
    Kit::account($seen, ['last_login_at' => now()->subDay()]);
    Kit::account($fresh, ['last_login_at' => null]);

    $this->actingAs(Kit::manager())->get(route('admin.governorate-accounts.index'))
        ->assertInertia(fn (Assert $page) => $page->where('rows', function ($rows) use ($seen, $fresh) {
            $rows = collect($rows)->keyBy('governorate_id');

            return $rows[$seen->id]['account']['last_login_at'] === now()->subDay()->toIso8601String()
                && $rows[$fresh->id]['account']['last_login_at'] === null;
        }));
});

it('creates the one account of a governorate with a one-time password and the portal role', function () {
    $governorate = Governorate::factory()->create();
    Kit::portalRole();

    $response = $this->actingAs(Kit::manager())
        ->post(route('admin.governorate-accounts.store'), ['name' => 'حساب محافظة تجريبي', 'username' => 'gov.create.fake', 'governorate_id' => $governorate->id])
        ->assertRedirect(route('admin.governorate-accounts.index'));

    $account = User::query()->where('username', 'gov.create.fake')->firstOrFail();
    $response->assertSessionHas('generated_password')->assertSessionHas('generated_username', 'gov.create.fake');
    expect($account->account_type)->toBe(AccountType::Governorate)
        ->and($account->governorate_id)->toBe($governorate->id)
        ->and($account->must_change_password)->toBeTrue()
        ->and($account->hasRole(RoleName::GovernorateStaff->value))->toBeTrue()
        ->and(accountAudit($account, AuditEvent::Created))->toBe(1);
});

it('refuses a second account for the same governorate with an Arabic message', function () {
    $governorate = Governorate::factory()->create();
    Kit::account($governorate);

    $this->actingAs(Kit::manager())
        ->post(route('admin.governorate-accounts.store'), ['name' => 'ثانٍ', 'username' => 'gov.second.fake', 'governorate_id' => $governorate->id])
        ->assertSessionHasErrors(['governorate_id' => trans('governorate_accounts.validation.governorate_taken')]);

    expect(User::query()->where('username', 'gov.second.fake')->exists())->toBeFalse();
});

it('refuses an unknown or closed governorate', function () {
    $closed = Governorate::factory()->create(['is_active' => false]);
    $manager = Kit::manager();

    foreach ([$closed->id, 999999] as $id) {
        $this->actingAs($manager)->post(route('admin.governorate-accounts.store'), ['name' => 'أ', 'username' => 'gov.unknown.fake', 'governorate_id' => $id])
            ->assertSessionHasErrors(['governorate_id' => trans('governorate_accounts.validation.governorate_unknown')]);
    }
});

it('keeps the one account per governorate in the database itself', function () {
    $governorate = Governorate::factory()->create();
    User::factory()->governorateAccount($governorate)->create();

    expect(fn () => User::factory()->governorateAccount($governorate)->create())->toThrow(UniqueConstraintViolationException::class);

    // Staff accounts that carry the same governorate do not collide: the key is empty for them.
    User::factory()->count(2)->create(['governorate_id' => $governorate->id]);
    expect(User::query()->where('governorate_id', $governorate->id)->count())->toBe(3);
});

it('applies the subset rule: a manager who lacks a permission of the portal role cannot create the account', function () {
    $governorate = Governorate::factory()->create();
    Kit::portalRole();
    $partial = Kit::manager(['users.manage', 'member_requests.view']);

    $this->actingAs($partial)
        ->post(route('admin.governorate-accounts.store'), ['name' => 'أ', 'username' => 'gov.subset.fake', 'governorate_id' => $governorate->id])
        ->assertForbidden();

    expect(User::query()->where('username', 'gov.subset.fake')->exists())->toBeFalse();
});

it('resets the password, resets the two-factor, deactivates and activates, auditing each', function () {
    $account = Kit::account(null, ['must_change_password' => false]);
    $manager = Kit::manager();
    $this->actingAs($manager);

    $this->post(route('admin.governorate-accounts.reset-password', $account))->assertSessionHas('generated_password');
    expect($account->refresh()->must_change_password)->toBeTrue();

    $this->post(route('admin.governorate-accounts.reset-two-factor', $account))->assertRedirect();
    $this->post(route('admin.governorate-accounts.deactivate', $account))->assertRedirect();
    expect($account->refresh()->is_active)->toBeFalse();
    $this->post(route('admin.governorate-accounts.activate', $account))->assertRedirect();
    expect($account->refresh()->is_active)->toBeTrue();

    foreach ([AuditEvent::PasswordReset, AuditEvent::TwoFactorReset, AuditEvent::Deactivated, AuditEvent::Activated] as $event) {
        expect(accountAudit($account, $event))->toBe(1);
    }
});

it('does not let these routes touch a staff account', function () {
    $staff = User::factory()->create();
    $this->actingAs(Kit::manager());

    foreach (['reset-password', 'reset-two-factor', 'activate', 'deactivate'] as $action) {
        $this->post(route("admin.governorate-accounts.{$action}", $staff))->assertForbidden();
    }
});

it('keeps governorate accounts off the general users screen and its routes', function () {
    $account = Kit::account(null, ['username' => 'gov.hidden.fake']);
    $staff = User::factory()->create(['username' => 'staff.visible.fake']);
    $this->actingAs(Kit::manager(['users.manage', 'roles.manage', ...RoleName::GovernorateStaff->defaultPermissions()]));

    $this->get(route('admin.users.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('users.data', fn ($rows) => collect($rows)->pluck('username')->contains('staff.visible.fake') && ! collect($rows)->pluck('username')->contains('gov.hidden.fake'))
        ->missing('governorates'));

    $this->get(route('admin.users.show', $account))->assertForbidden();
    $this->put(route('admin.users.update', $account), ['name' => 'x', 'username' => 'gov.hidden.fake'])->assertForbidden();
    $this->post(route('admin.users.reset-password', $account))->assertForbidden();
    $this->post(route('admin.users.deactivate', $account))->assertForbidden();
    expect($staff->exists)->toBeTrue();
});

it('hides the portal role from the users and roles screens and refuses to assign it', function () {
    Kit::portalRole();
    $staff = User::factory()->create();
    $actor = Kit::manager(['users.manage', 'roles.manage', ...RoleName::GovernorateStaff->defaultPermissions()]);

    $this->actingAs($actor)->get(route('admin.users.show', $staff))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('roleOptions', fn ($roles) => ! collect($roles)->pluck('name')->contains(RoleName::GovernorateStaff->value)));
    $this->get(route('roles.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('roles', fn ($roles) => ! collect($roles)->pluck('label')->contains(RoleName::GovernorateStaff->label())));

    $this->put(route('admin.users.access.update', $staff), ['roles' => [RoleName::GovernorateStaff->value]])->assertSessionHasErrors('roles.0');
    expect($staff->refresh()->hasRole(RoleName::GovernorateStaff->value))->toBeFalse();
});

it('cannot edit or delete the portal role through the roles screen', function () {
    $role = Kit::portalRole();
    $this->actingAs(Kit::manager(['roles.manage', 'users.manage', ...RoleName::GovernorateStaff->defaultPermissions()]));

    $this->put(route('roles.matrix.update'), ['permissions' => [$role->id => ['member_requests.view']]])->assertNotFound();
    $this->delete(route('roles.destroy', $role->id))->assertNotFound();

    expect($role->permissions()->count())->toBe(count(RoleName::GovernorateStaff->defaultPermissions()));
});

it('ignores a governorate sent to the general user form', function () {
    $governorate = Governorate::factory()->create();

    $this->actingAs(Kit::manager())
        ->post(route('admin.users.store'), ['name' => 'مستخدم', 'username' => 'staff.form.fake', 'governorate_id' => $governorate->id])
        ->assertSessionHasNoErrors();

    $created = User::query()->where('username', 'staff.form.fake')->firstOrFail();
    expect($created->governorate_id)->toBeNull()->and($created->account_type)->toBe(AccountType::Staff);
});
