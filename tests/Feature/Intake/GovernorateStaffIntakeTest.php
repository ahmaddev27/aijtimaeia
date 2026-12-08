<?php

use App\Enums\RoleName;
use App\Models\Governorate;
use App\Models\User;
use App\Support\IntakePeriod;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\FakeViteManifest;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

function staffIntakeMigration(): object
{
    return require database_path('migrations/2026_12_11_100001_add_intake_quota_permission_and_staff_intake.php');
}

function staffRoleNames(): array
{
    return Role::findByName(RoleName::GovernorateStaff->value, 'web')->permissions()->orderBy('name')->pluck('name')->all();
}

beforeEach(function () {
    FakeViteManifest::install();
    IntakeTestKit::useKey();
    $this->seed(RolesAndPermissionsSeeder::class);
    RateLimiter::clear('export');
    $this->own = Governorate::factory()->create(['intake_open' => false]);
    $this->foreign = Governorate::factory()->create(['intake_open' => false]);
    $this->month = IntakePeriod::toMonth(IntakePeriod::current());
    $this->staff = User::factory()->create(['governorate_id' => $this->own->id])->assignRole(RoleName::GovernorateStaff->value);
    $this->ownTicket = IntakeTestKit::ticket($this->own, [], '13579100');
    $this->foreignTicket = IntakeTestKit::ticket($this->foreign, [], '24681000');
});

afterEach(fn () => FakeViteManifest::remove());

describe('the ready governorate staff role on its own governorate', function () {
    it('serves every ticket route and the switch', function () {
        IntakeTestKit::quota($this->own, 5);
        $scope = ['governorate_id' => $this->own->id, 'period' => $this->month];
        $as = fn () => $this->actingAs($this->staff);

        $as()->get(route('admin.intake-tickets.index', $scope))->assertOk();
        $as()->postJson(route('admin.intake-tickets.generate'), $scope + ['count' => 1])->assertCreated();
        $as()->postJson(route('admin.intake-tickets.reveal', $this->ownTicket->id))->assertOk()->assertExactJson(['code' => '13579100']);
        $as()->patchJson(route('admin.intake-tickets.note', $this->ownTicket->id), ['note' => 'x'])->assertRedirect();
        $as()->get(route('exports.download', ['type' => 'intake_tickets'] + $scope))->assertOk();
        $as()->postJson(route('admin.intake-tickets.revoke', $this->ownTicket->id))->assertRedirect();
        $as()->postJson(route('admin.intake-tickets.revoke-all'), $scope)->assertRedirect();
        $as()->get(route('admin.member-intake.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->has('governorates', 1)->where('governorates.0.id', $this->own->id));
        $as()->putJson(route('admin.member-intake.update', $this->own->id), ['open' => true])->assertRedirect();
        expect($this->own->refresh()->intake_open)->toBeTrue();
    });

    it('lists only its governorate in the overview', function () {
        $this->actingAs($this->staff)->get(route('admin.intake-tickets.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('overview', 1)->where('overview.0.id', $this->own->id));
    });
});

describe('the ready governorate staff role on another governorate', function () {
    it('is refused on every ticket route and the switch', function () {
        $scope = ['governorate_id' => $this->foreign->id, 'period' => $this->month];
        $as = fn () => $this->actingAs($this->staff);

        $as()->get(route('admin.intake-tickets.index', $scope))->assertForbidden();
        $as()->postJson(route('admin.intake-tickets.generate'), $scope + ['count' => 1])->assertForbidden();
        $as()->postJson(route('admin.intake-tickets.reveal', $this->foreignTicket->id))->assertForbidden();
        $as()->patchJson(route('admin.intake-tickets.note', $this->foreignTicket->id), ['note' => 'x'])->assertForbidden();
        $as()->get(route('exports.download', ['type' => 'intake_tickets'] + $scope))->assertForbidden();
        $as()->postJson(route('admin.intake-tickets.revoke', $this->foreignTicket->id))->assertForbidden();
        $as()->postJson(route('admin.intake-tickets.revoke-all'), $scope)->assertForbidden();
        $as()->putJson(route('admin.member-intake.update', $this->foreign->id), ['open' => true])->assertForbidden();
        expect($this->foreign->refresh()->intake_open)->toBeFalse()->and($this->foreignTicket->refresh()->status->value)->toBe('active');
    });
});

describe('generating beyond an earlier quota', function () {
    it('is refused to the staff, who may only use what is left', function () {
        IntakeTestKit::quota($this->own, 2);
        $body = ['governorate_id' => $this->own->id, 'period' => $this->month, 'count' => 3];

        $this->actingAs($this->staff)->postJson(route('admin.intake-tickets.generate'), $body)
            ->assertStatus(422)->assertJsonValidationErrors('count');
        $this->actingAs($this->staff)->get(route('admin.intake-tickets.index'))
            ->assertInertia(fn ($page) => $page->where('overview.0.allowance', 2));
    });

    it('is refused to anyone who holds manage without the quota permission', function () {
        $manager = IntakeTestKit::userWith(['intake_tickets.manage', 'member_requests.all_governorates']);

        $this->actingAs($manager)
            ->postJson(route('admin.intake-tickets.generate'), ['governorate_id' => $this->own->id, 'period' => $this->month, 'count' => 1])
            ->assertStatus(422);
    });

    it('is allowed to an administrator, with no quota set first', function () {
        $this->actingAs(IntakeTestKit::manager())
            ->postJson(route('admin.intake-tickets.generate'), ['governorate_id' => $this->foreign->id, 'period' => $this->month, 'count' => 50])
            ->assertCreated();

        $this->actingAs(IntakeTestKit::manager())->get(route('admin.intake-tickets.index'))
            ->assertInertia(fn ($page) => $page->where('overview.0.allowance', null));
    });
});

describe('the grants', function () {
    it('gives the seeder roles the same set as the migration', function () {
        Role::query()->whereIn('name', [RoleName::GovernorateStaff->value, RoleName::SystemManager->value])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->seed(RolesAndPermissionsSeeder::class);

        expect(staffRoleNames())->toContain('intake_tickets.manage', 'member_requests.toggle_intake')->not->toContain('intake_tickets.set_quota')
            ->and(Role::findByName(RoleName::SystemManager->value, 'web')->hasPermissionTo('intake_tickets.set_quota'))->toBeTrue();
    });

    it('grants the quota to every holder of manage, and the tickets and the switch to the staff role, once', function () {
        $holder = Role::findOrCreate('quota_holder', 'web')->syncPermissions([PermissionModel::findOrCreate('intake_tickets.manage', 'web')]);
        $other = Role::findOrCreate(RoleName::ReportsViewer->value, 'web')->syncPermissions([PermissionModel::findOrCreate('reports.view', 'web')]);
        Role::findByName(RoleName::GovernorateStaff->value, 'web')->syncPermissions(['external_cases.view']);
        PermissionModel::query()->where('name', 'intake_tickets.set_quota')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        staffIntakeMigration()->up();
        staffIntakeMigration()->up();

        expect($holder->refresh()->permissions()->orderBy('name')->pluck('name')->all())->toBe(['intake_tickets.manage', 'intake_tickets.set_quota'])
            ->and($other->refresh()->permissions()->pluck('name')->all())->toBe(['reports.view'])
            ->and(staffRoleNames())->toBe(['external_cases.view', 'intake_tickets.manage', 'member_requests.toggle_intake']);
    });

    it('reverses by taking the staff grants back and dropping the quota permission', function () {
        $holder = Role::findOrCreate('quota_holder', 'web')->syncPermissions([PermissionModel::findOrCreate('intake_tickets.manage', 'web')]);

        staffIntakeMigration()->down();

        expect(staffRoleNames())->not->toContain('intake_tickets.manage')->not->toContain('member_requests.toggle_intake')
            ->and(PermissionModel::query()->where('name', 'intake_tickets.set_quota')->exists())->toBeFalse()
            ->and($holder->refresh()->permissions()->pluck('name')->all())->toBe(['intake_tickets.manage']);
    });
});
