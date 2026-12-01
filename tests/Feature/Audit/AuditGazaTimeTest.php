<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Models\User;
use App\Services\Audit\AuditFilters;
use App\Services\Audit\AuditLogger;
use App\Services\Audit\AuditRowPresenter;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.business_timezone' => 'Asia/Gaza']);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->viewer = User::factory()->create()->givePermissionTo('audit.view');
});

function entryAt(string $utc): Activity
{
    app(AuditLogger::class)->event(AuditLogName::Settings, AuditEvent::Updated);
    $entry = Activity::query()->latest('id')->firstOrFail();
    $entry->forceFill(['created_at' => $utc, 'updated_at' => $utc])->saveQuietly();

    return $entry->refresh();
}

it('shows the time in Gaza in winter (UTC+2) and in summer (UTC+3)', function (string $utc, string $shown) {
    $row = app(AuditRowPresenter::class)->forScreen(entryAt($utc));

    expect($row['at'])->toBe($shown);
})->with([
    'winter' => ['2026-01-15 10:00:00', '15-01-2026 12:00'],
    'summer' => ['2026-07-15 10:00:00', '15-07-2026 13:00'],
    'after Gaza midnight' => ['2026-01-15 22:30:00', '16-01-2026 00:30'],
]);

it('exports the same Gaza time as the screen', function () {
    $entry = entryAt('2026-07-15 10:00:00');

    expect(app(AuditRowPresenter::class)->forExport($entry)[0])->toBe('15-07-2026 13:00');
});

it('turns a Gaza day into the matching UTC range', function () {
    $filters = AuditFilters::fromInput(['from' => '2026-01-16', 'to' => '2026-01-16']);

    expect($filters->from->format('Y-m-d H:i:s'))->toBe('2026-01-15 22:00:00')
        ->and($filters->to->format('Y-m-d H:i:s'))->toBe('2026-01-16 21:59:59')
        ->and($filters->from->timezoneName)->toBe('UTC')
        ->and($filters->fromDay())->toBe('2026-01-16')
        ->and($filters->toDay())->toBe('2026-01-16');
});

it('defaults the period to the last seven Gaza days ending today in Gaza', function () {
    $this->travelTo(CarbonImmutable::parse('2026-01-15 22:30:00', 'UTC'));

    $filters = AuditFilters::fromInput([]);

    expect($filters->toDay())->toBe('2026-01-16')
        ->and($filters->fromDay())->toBe('2026-01-10');
});

it('lists an event after Gaza midnight under the Gaza day, not the UTC day', function () {
    entryAt('2026-01-15 22:30:00');

    $count = fn (string $day) => test()->actingAs($this->viewer)
        ->get(route('audit.index', ['from' => $day, 'to' => $day, 'log_name' => 'settings']))
        ->assertOk();

    $count('2026-01-16')->assertInertia(fn (Assert $page) => $page->has('entries.data', 1));
    $count('2026-01-15')->assertInertia(fn (Assert $page) => $page->has('entries.data', 0));
});
