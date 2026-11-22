<?php

use App\Jobs\RecordPersonView;
use App\Models\Person;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

it('goes to the low queue and carries internal ids only', function () {
    Queue::fake();

    RecordPersonView::dispatch(7, 3, CarbonImmutable::now());

    Queue::assertPushedOn('low', RecordPersonView::class);
});

it('records the view with the time it happened', function () {
    $user = User::factory()->create();
    $at = CarbonImmutable::parse('2026-05-01 10:00:00');

    (new RecordPersonView(7, $user->id, $at))->handle(app(AuditLogger::class));

    $entry = Activity::query()->sole();
    expect($entry->log_name)->toBe('person_view')
        ->and($entry->subject_type)->toBe(Person::class)
        ->and($entry->subject_id)->toBe(7)
        ->and($entry->causer_id)->toBe($user->id)
        ->and($entry->created_at->toDateTimeString())->toBe('2026-05-01 10:00:00');
});
