<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

function logger_(): AuditLogger
{
    return app(AuditLogger::class);
}

it('logs only the fields that changed with their old and new values', function () {
    $subject = User::factory()->create();

    logger_()->updated(AuditLogName::User, $subject, ['name' => 'قديم', 'email' => 'a@example.test'], ['name' => 'جديد', 'email' => 'a@example.test']);

    $entry = Activity::query()->sole();
    expect($entry->event)->toBe('updated')
        ->and($entry->log_name)->toBe('user')
        ->and($entry->attribute_changes->get('old'))->toBe(['name' => 'قديم'])
        ->and($entry->attribute_changes->get('attributes'))->toBe(['name' => 'جديد']);
});

it('writes nothing when nothing changed', function () {
    logger_()->updated(AuditLogName::User, User::factory()->create(), ['name' => 'س'], ['name' => 'س']);

    expect(Activity::query()->count())->toBe(0);
});

it('never stores the secret fields', function () {
    $subject = User::factory()->create();
    $secrets = ['search_name' => 'x', 'password' => 'x', 'two_factor_secret' => 'x', 'two_factor_recovery_codes' => 'x',
        'remember_token' => 'x', 'person_snapshot' => 'x', 'raw_data' => 'x'];

    logger_()->created(AuditLogName::User, $subject, [...$secrets, 'name' => 'ظاهر']);
    logger_()->updated(AuditLogName::User, $subject, [], [...$secrets, 'name' => 'ظاهر']);

    foreach (Activity::query()->get() as $entry) {
        $stored = json_encode($entry->attribute_changes, JSON_UNESCAPED_UNICODE);
        foreach (array_keys($secrets) as $field) {
            expect($stored)->not->toContain($field);
        }
        expect($stored)->toContain('ظاهر');
    }
});

it('records the status change, the causer and the subject by internal id', function () {
    $actor = User::factory()->create();
    $subject = User::factory()->create();
    test()->actingAs($actor);

    logger_()->statusChanged(AuditLogName::User, $subject, 'active', 'inactive');

    $entry = Activity::query()->sole();
    expect($entry->event)->toBe('status_changed')
        ->and($entry->causer_id)->toBe($actor->id)
        ->and($entry->subject_id)->toBe($subject->id)
        ->and($entry->subject_type)->toBe(User::class);
});

it('logs an export with filter keys and text lengths only', function () {
    logger_()->exported('persons', ['q' => 'نص بحث حر', 'sector' => 3, 'empty' => null, 'list' => []], 42);

    $properties = Activity::query()->sole()->properties;
    expect($properties['filter_keys'])->toBe(['q', 'sector'])
        ->and($properties['text_lengths'])->toBe(['q' => mb_strlen('نص بحث حر')])
        ->and($properties['rows'])->toBe(42)
        ->and(json_encode($properties))->not->toContain('نص بحث حر');
});

it('rolls the entry back with the action when the transaction fails', function () {
    $subject = User::factory()->create();

    try {
        DB::transaction(function () use ($subject) {
            logger_()->event(AuditLogName::User, AuditEvent::Deactivated, $subject);
            throw new RuntimeException('boom');
        });
    } catch (RuntimeException) {
    }

    expect(Activity::query()->count())->toBe(0);
});

it('keeps the entry with the action when the transaction commits', function () {
    $subject = User::factory()->create();

    DB::transaction(fn () => logger_()->event(AuditLogName::User, AuditEvent::Deactivated, $subject));

    expect(Activity::query()->count())->toBe(1);
});
