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
    config(['app.business_timezone' => 'Europe/Bucharest']);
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

it('shows the time in business time in winter (UTC+2) and in summer (UTC+3)', function (string $utc, string $shown) {
    $row = app(AuditRowPresenter::class)->forScreen(entryAt($utc));

    expect($row['at'])->toBe($shown);
})->with([
    'winter' => ['2026-01-15 10:00:00', '15-01-2026 12:00'],
    'summer' => ['2026-07-15 10:00:00', '15-07-2026 13:00'],
    'after business midnight' => ['2026-01-15 22:30:00', '16-01-2026 00:30'],
]);

it('exports the same business time as the screen', function () {
    $entry = entryAt('2026-07-15 10:00:00');

    expect(app(AuditRowPresenter::class)->forExport($entry)[0])->toBe('15-07-2026 13:00');
});

it('turns a business day into the matching UTC range', function () {
    $filters = AuditFilters::fromInput(['from' => '2026-01-16', 'to' => '2026-01-16']);

    expect($filters->from->format('Y-m-d H:i:s'))->toBe('2026-01-15 22:00:00')
        ->and($filters->to->format('Y-m-d H:i:s'))->toBe('2026-01-16 21:59:59')
        ->and($filters->from->timezoneName)->toBe('UTC')
        ->and($filters->fromDay())->toBe('2026-01-16')
        ->and($filters->toDay())->toBe('2026-01-16');
});

it('defaults the period to the last seven business days ending today in business time', function () {
    $this->travelTo(CarbonImmutable::parse('2026-01-15 22:30:00', 'UTC'));

    $filters = AuditFilters::fromInput([]);

    expect($filters->toDay())->toBe('2026-01-16')
        ->and($filters->fromDay())->toBe('2026-01-10');
});

it('lists an event after business midnight under the business day, not the UTC day', function () {
    entryAt('2026-01-15 22:30:00');

    $count = fn (string $day) => test()->actingAs($this->viewer)
        ->get(route('audit.index', ['from' => $day, 'to' => $day, 'log_name' => 'settings']))
        ->assertOk();

    $count('2026-01-16')->assertInertia(fn (Assert $page) => $page->has('entries.data', 1));
    $count('2026-01-15')->assertInertia(fn (Assert $page) => $page->has('entries.data', 0));
});

/**
 * The local days of the business zone clock changes of 2026 in the installed tz database, read from the database itself so
 * the test follows its rules instead of repeating them.
 *
 * @return array<string, array{0: string, 1: int}> day => [day, expected length in hours]
 */
function businessTransitionDays(): array
{
    $zone = new DateTimeZone('Europe/Bucharest');
    $transitions = array_slice($zone->getTransitions(strtotime('2026-01-01 UTC'), strtotime('2026-12-31 UTC')), 1);
    $days = [];

    foreach ($transitions as $index => $transition) {
        $day = CarbonImmutable::createFromTimestamp($transition['ts'], 'Europe/Bucharest')->toDateString();
        $days["clock change $day"] = [$day, $index === 0 ? 23 : 25];
    }

    return $days;
}

it('has two clock changes in business time in 2026', function () {
    expect(businessTransitionDays())->toHaveCount(2);
});

it('covers a whole 23 or 25 hour business day on a clock change day', function (string $day, int $hours) {
    $filters = AuditFilters::fromInput(['from' => $day, 'to' => $day]);
    $before = AuditFilters::fromInput(['from' => CarbonImmutable::parse($day)->subDay()->toDateString(), 'to' => CarbonImmutable::parse($day)->subDay()->toDateString()]);
    $after = AuditFilters::fromInput(['from' => CarbonImmutable::parse($day)->addDay()->toDateString(), 'to' => CarbonImmutable::parse($day)->addDay()->toDateString()]);

    expect(($filters->to->getTimestamp() - $filters->from->getTimestamp() + 1) / 3600)->toEqual($hours)
        ->and($before->to->getTimestamp() + 1)->toBe($filters->from->getTimestamp())
        ->and($filters->to->getTimestamp() + 1)->toBe($after->from->getTimestamp());
})->with(fn () => businessTransitionDays());

it('files the last second of a clock change day under it and the next local midnight under the next day', function (string $day) {
    $filters = AuditFilters::fromInput(['from' => $day, 'to' => $day]);
    entryAt($filters->to->format('Y-m-d H:i:s'));
    entryAt($filters->to->addSecond()->format('Y-m-d H:i:s'));
    $next = CarbonImmutable::parse($day)->addDay()->toDateString();

    $count = fn (string $date) => test()->actingAs($this->viewer)
        ->get(route('audit.index', ['from' => $date, 'to' => $date, 'log_name' => 'settings']));

    $count($day)->assertInertia(fn (Assert $page) => $page->has('entries.data', 1));
    $count($next)->assertInertia(fn (Assert $page) => $page->has('entries.data', 1));
})->with(fn () => array_map(fn (array $row): array => [$row[0]], businessTransitionDays()));
