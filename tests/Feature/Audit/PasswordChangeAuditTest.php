<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\PasswordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function ownPasswordChange(User $user): void
{
    test()->actingAs($user)->from(route('profile.edit'))->put(route('user-password.update'), [
        'current_password' => 'password',
        'password' => 'brand-new-pass1',
        'password_confirmation' => 'brand-new-pass1',
    ])->assertSessionHasNoErrors();
}

/** @return list<Activity> */
function passwordEntriesOf(User $user): array
{
    return Activity::query()
        ->where('log_name', AuditLogName::User->value)
        ->where('subject_id', $user->id)
        ->whereIn('event', [AuditEvent::PasswordChanged->value, AuditEvent::PasswordReset->value])
        ->get()->all();
}

it('writes one entry with the right event, causer and subject when a user changes their own password', function () {
    $user = User::factory()->create();

    ownPasswordChange($user);

    $entries = passwordEntriesOf($user);

    expect($entries)->toHaveCount(1)
        ->and($entries[0]->event)->toBe(AuditEvent::PasswordChanged->value)
        ->and($entries[0]->causer_id)->toBe($user->id)
        ->and($entries[0]->subject_id)->toBe($user->id)
        ->and($entries[0]->subject_type)->toBe($user->getMorphClass());
});

it('writes the entry for the forced change of a temporary password too', function () {
    $user = User::factory()->mustChangePassword()->create();

    ownPasswordChange($user);

    expect(passwordEntriesOf($user))->toHaveCount(1)
        ->and($user->fresh()->must_change_password)->toBeFalse();
});

it('keeps every trace of the password out of the entry', function () {
    $user = User::factory()->create();

    ownPasswordChange($user);

    $entry = passwordEntriesOf($user)[0];
    $stored = json_encode([$entry->properties, $entry->attribute_changes]);

    expect($entry->properties->toArray())->toBe([])
        ->and($stored)->not->toContain('brand-new-pass1')
        ->not->toContain($user->fresh()->password)
        ->and(Hash::check('brand-new-pass1', $user->fresh()->password))->toBeTrue();
});

it('writes nothing for a refused change', function () {
    $user = User::factory()->create();

    test()->actingAs($user)->from(route('profile.edit'))->put(route('user-password.update'), [
        'current_password' => 'wrong',
        'password' => 'brand-new-pass1',
        'password_confirmation' => 'brand-new-pass1',
    ])->assertSessionHasErrors('current_password');

    expect(passwordEntriesOf($user))->toBe([]);
});

it('rolls the new password back when the audit write fails', function () {
    $user = User::factory()->create();
    $before = $user->password;
    $this->mock(AuditLogger::class)->shouldReceive('event')->andThrow(new RuntimeException('boom'));

    expect(fn () => app(PasswordService::class)->change($user, 'brand-new-pass1'))
        ->toThrow(RuntimeException::class)
        ->and($user->fresh()->password)->toBe($before);
});

it('still writes only the reset event when an admin resets a password', function () {
    Permission::findOrCreate('users.manage', 'web');
    $admin = User::factory()->create()->givePermissionTo('users.manage');
    $target = User::factory()->create();

    $this->actingAs($admin)->post(route('admin.users.reset-password', $target));

    $entries = passwordEntriesOf($target);

    expect($entries)->toHaveCount(1)
        ->and($entries[0]->event)->toBe(AuditEvent::PasswordReset->value)
        ->and($entries[0]->causer_id)->toBe($admin->id);
});

it('lists the new event with its Arabic label', function () {
    expect(AuditEvent::PasswordChanged->label())->toBe('تغيير كلمة المرور');
});
