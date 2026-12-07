<?php

use App\Enums\RoleName;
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

it('grants the five permissions to the system manager only, once', function () {
    $manager = Role::findOrCreate(RoleName::SystemManager->value, 'web');
    $other = Role::findOrCreate(RoleName::ReportsViewer->value, 'web');

    intakeGrant()->up();
    intakeGrant()->up();

    expect(heldIntake($manager))->toBe(INTAKE_PERMISSIONS)->and(heldIntake($other))->toBe([])
        ->and(PermissionModel::query()->where('name', 'like', 'member_requests.%')->orWhere('name', 'like', 'intake_tickets.%')->count())->toBe(5);
});

it('reverses cleanly', function () {
    $manager = Role::findOrCreate(RoleName::SystemManager->value, 'web');
    intakeGrant()->up();

    intakeGrant()->down();

    expect(heldIntake($manager))->toBe([])->and(PermissionModel::query()->where('name', 'like', 'intake_tickets.%')->count())->toBe(0);
});

it('has the intake schema: no national id column, the unique hash and the switch', function () {
    expect(Schema::hasColumns('intake_tickets', ['code_hmac', 'code_encrypted', 'expires_at', 'failed_attempts', 'used_person_id']))->toBeTrue()
        ->and(Schema::hasColumn('intake_tickets', 'national_id'))->toBeFalse()
        ->and(Schema::hasColumn('governorates', 'intake_open'))->toBeTrue()
        ->and(Schema::hasTable('governorate_intake_quotas'))->toBeTrue();
});

it('refuses two tickets with the same hash', function () {
    IntakeTestKit::useKey();
    $g = Governorate::factory()->create();
    IntakeTestKit::ticket($g, [], '123123');

    expect(fn () => IntakeTestKit::ticket($g, [], '123123'))->toThrow(UniqueConstraintViolationException::class);
});

it('refuses to hash a number when the secret is missing', function () {
    config(['intake.ticket_key' => null]);

    expect(fn () => app(TicketCodeCodec::class)->hash('123456'))->toThrow(RuntimeException::class);
});
