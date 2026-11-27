<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\RoleName;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

function auditManager(): User
{
    Permission::findOrCreate('users.manage', 'web');
    Permission::findOrCreate('reports.view', 'web');

    return User::factory()->create()->givePermissionTo(['users.manage', 'reports.view']);
}

function userEvents(): array
{
    return Activity::query()->where('log_name', AuditLogName::User->value)->pluck('event')->all();
}

it('audits the user lifecycle with the actor as causer', function () {
    $actor = auditManager();
    $this->actingAs($actor)->post(route('admin.users.store'), ['name' => 'أمل تجريبية', 'username' => 'audit.fake']);
    $target = User::where('username', 'audit.fake')->firstOrFail();

    $this->post(route('admin.users.deactivate', $target));
    $this->post(route('admin.users.activate', $target));
    $this->post(route('admin.users.reset-password', $target));
    $this->post(route('admin.users.reset-two-factor', $target));

    expect(userEvents())->toBe([
        AuditEvent::Created->value,
        AuditEvent::Deactivated->value,
        AuditEvent::Activated->value,
        AuditEvent::PasswordReset->value,
        AuditEvent::TwoFactorReset->value,
    ])->and(Activity::query()->where('log_name', 'user')->where('causer_id', '!=', $actor->id)->count())->toBe(0);
});

it('audits an update with field names only and skips an unchanged one', function () {
    $target = User::factory()->create(['name' => 'اسم قديم', 'username' => 'same.fake']);
    $this->actingAs(auditManager());

    $this->put(route('admin.users.update', $target), ['name' => 'اسم قديم', 'username' => 'same.fake']);
    expect(userEvents())->toBe([]);

    $this->put(route('admin.users.update', $target), ['name' => 'اسم جديد', 'username' => 'same.fake']);
    $entry = Activity::query()->where('log_name', 'user')->firstOrFail();

    expect($entry->properties->toArray())->toBe(['fields' => ['name']])
        ->and(json_encode($entry->getAttributes()))->not->toContain('اسم');
});

it('audits an access change', function () {
    $actor = auditManager();
    Role::findOrCreate(RoleName::ReportsViewer->value, 'web')->givePermissionTo('reports.view');
    $target = User::factory()->create();

    $this->actingAs($actor)->put(route('admin.users.access.update', $target), [
        'roles' => [RoleName::ReportsViewer->value],
    ]);

    expect(userEvents())->toBe([AuditEvent::RolesChanged->value]);
});

it('rolls the user change back when the audit write fails', function () {
    $target = User::factory()->create(['is_active' => true]);
    $this->mock(AuditLogger::class)->shouldReceive('event')->andThrow(new RuntimeException('boom'));

    $this->withoutExceptionHandling();

    expect(fn () => $this->actingAs(auditManager())->post(route('admin.users.deactivate', $target)))
        ->toThrow(RuntimeException::class)
        ->and($target->fresh()->is_active)->toBeTrue();
});
