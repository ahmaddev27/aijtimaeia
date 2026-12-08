<?php

use App\Enums\RoleName;
use App\Exceptions\TicketKeyMissingException;
use App\Models\Governorate;
use App\Services\Intake\TicketCodeCodec;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

const INTAKE_PERMISSIONS = [
    'intake_tickets.manage', 'member_requests.all_governorates', 'member_requests.review',
    'member_requests.toggle_intake', 'member_requests.view',
];

function intakeGrant(): object
{
    return require database_path('migrations/2026_12_08_100004_grant_member_requests_to_system_manager.php');
}

function heldIntake(Role $role): array
{
    return $role->permissions()->where(fn ($q) => $q->where('name', 'like', 'member_requests.%')->orWhere('name', 'like', 'intake_tickets.%'))
        ->orderBy('name')->pluck('name')->all();
}

it('grants the five permissions (the quota permission already exists from its own step) to the system manager only, once', function () {
    $manager = Role::findOrCreate(RoleName::SystemManager->value, 'web');
    $other = Role::findOrCreate(RoleName::ReportsViewer->value, 'web');

    intakeGrant()->up();
    intakeGrant()->up();

    expect(heldIntake($manager))->toBe(INTAKE_PERMISSIONS)->and(heldIntake($other))->toBe([])
        ->and(PermissionModel::query()->where('name', 'like', 'member_requests.%')->orWhere('name', 'like', 'intake_tickets.%')->count())->toBe(6);
});

it('reverses cleanly', function () {
    $manager = Role::findOrCreate(RoleName::SystemManager->value, 'web');
    intakeGrant()->up();

    intakeGrant()->down();

    expect(heldIntake($manager))->toBe([])->and(PermissionModel::query()->where('name', 'like', 'intake_tickets.%')->where('name', '!=', 'intake_tickets.set_quota')->count())->toBe(0);
});

it('keeps what the role already holds, in both directions', function () {
    $held = ['persons.view', 'reports.view'];
    foreach ($held as $name) {
        PermissionModel::findOrCreate($name, 'web');
    }
    $manager = Role::findOrCreate(RoleName::SystemManager->value, 'web')->syncPermissions($held);
    $other = Role::findOrCreate(RoleName::ReportsViewer->value, 'web')->syncPermissions(['reports.view']);

    intakeGrant()->up();

    expect($manager->refresh()->permissions()->pluck('name')->sort()->values()->all())->toBe(['intake_tickets.manage', 'member_requests.all_governorates', 'member_requests.review', 'member_requests.toggle_intake', 'member_requests.view', 'persons.view', 'reports.view'])
        ->and($other->refresh()->permissions()->pluck('name')->all())->toBe(['reports.view']);

    intakeGrant()->down();

    expect($manager->refresh()->permissions()->pluck('name')->sort()->values()->all())->toBe($held)
        ->and($other->refresh()->permissions()->pluck('name')->all())->toBe(['reports.view'])
        ->and(PermissionModel::query()->whereIn('name', $held)->count())->toBe(2);
});

it('has the intake schema: no national id column, the permanent and the unique active hash, and the switch', function () {
    expect(Schema::hasColumns('intake_tickets', ['code_hmac', 'active_code_hmac', 'code_encrypted', 'expires_at', 'failed_attempts', 'used_person_id']))->toBeTrue()
        ->and(Schema::hasColumn('intake_tickets', 'national_id'))->toBeFalse()
        ->and(Schema::hasColumn('governorates', 'intake_open'))->toBeTrue()
        ->and(Schema::hasTable('governorate_intake_quotas'))->toBeTrue();
});

it('refuses two active tickets with the same number', function () {
    IntakeTestKit::useKey();
    $g = Governorate::factory()->create();
    IntakeTestKit::ticket($g, [], '12312300');

    expect(fn () => IntakeTestKit::ticket($g, [], '12312300'))->toThrow(UniqueConstraintViolationException::class);
});

it('indexes the permanent hash without making it unique and makes the active hash unique', function () {
    $indexes = collect(Schema::getIndexes('intake_tickets'))->keyBy('name');

    expect($indexes['idx_intake_tickets_code_hmac']['unique'])->toBeFalse()
        ->and($indexes['uq_intake_tickets_active_code_hmac']['unique'])->toBeTrue()
        ->and($indexes['uq_intake_tickets_active_code_hmac']['columns'])->toBe(['active_code_hmac']);
});

it('refuses to hash a number when the secret is missing', function () {
    config(['intake.ticket_key' => null]);

    expect(fn () => app(TicketCodeCodec::class)->hash('12345600'))->toThrow(TicketKeyMissingException::class);
});
