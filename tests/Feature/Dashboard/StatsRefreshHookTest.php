<?php

use App\Events\DataVersionBumped;
use App\Jobs\RefreshDashboardStatsJob;
use App\Models\Person;
use App\Models\User;
use App\Services\Reports\DashboardStatsService;
use App\Support\DataVersion;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\QueueManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(fn () => Cache::flush());

it('is the unique, delayed, retried job on the low queue after commit', function () {
    $job = new RefreshDashboardStatsJob;

    expect($job)->toBeInstanceOf(ShouldQueue::class)->toBeInstanceOf(ShouldBeUniqueUntilProcessing::class)
        ->and($job->queue)->toBe('low')
        ->and($job->delay)->toBe(5)
        ->and($job->uniqueFor)->toBe(60)
        ->and($job->tries)->toBe(3)
        ->and($job->backoff)->toBe([10, 60, 300])
        ->and($job->afterCommit)->toBeTrue()
        ->and(config('horizon.defaults.supervisor-1.queue'))->toContain('low');
});

it('queues one job for ten consecutive writes', function () {
    Queue::fake();

    foreach (range(1, 10) as $ignored) {
        DB::transaction(fn () => DataVersion::bumpAfterCommit());
    }

    Queue::assertPushed(RefreshDashboardStatsJob::class, 1);
});

it('queues nothing when the transaction is rolled back', function () {
    Queue::fake();
    $version = DataVersion::current();

    try {
        DB::transaction(function () {
            DataVersion::bumpAfterCommit();

            throw new RuntimeException('cancelled');
        });
    } catch (RuntimeException) {
        // The write was cancelled on purpose.
    }

    Queue::assertNothingPushed();
    expect(DataVersion::current())->toBe($version);
});

it('listens to the version bump event', function () {
    expect(Event::hasListeners(DataVersionBumped::class))->toBeTrue();
});

it('still bumps the version when the queue is down, and logs the exception class only', function () {
    Log::spy();
    $queue = Mockery::mock(QueueManager::class);
    $queue->shouldReceive('connection')->andThrow(new RuntimeException('redis down for 1234567890'));
    app()->instance('queue', $queue);
    $version = DataVersion::current();

    DataVersion::bump();

    expect(DataVersion::current())->toBe($version + 1);
    Log::shouldHaveReceived('warning')->once()->with('dashboard stats refresh could not be queued', ['exception' => RuntimeException::class]);
});

it('carries no personal data in its payload', function () {
    $person = Person::factory()->create();
    $payload = serialize(new RefreshDashboardStatsJob);

    expect($payload)->not->toContain($person->full_name)->not->toContain((string) $person->national_id)
        ->and(array_keys(get_object_vars(new RefreshDashboardStatsJob)))->not->toContain('personId', 'caseStudyId');
});

it('refreshes the stats after a lookup edit, a writer that is already on main', function () {
    Queue::fake();
    Permission::findOrCreate('lookups.manage', 'web');
    $this->actingAs(User::factory()->create()->givePermissionTo('lookups.manage'));

    $this->post(route('admin.lookups.store', ['type' => 'org_task']), ['name' => 'مهمة اختبار'])->assertRedirect();

    Queue::assertPushed(RefreshDashboardStatsJob::class, 1);
});

it('updates the cached stats when a worker processes the job', function () {
    config(['queue.default' => 'database']);
    Person::factory()->count(3)->create();
    Cache::forever('stats:dashboard', ['persons' => 0]);
    Cache::forever('stats:dashboard:meta', ['computed_at' => '2020-01-01T00:00:00+00:00', 'data_version' => 0]);

    DataVersion::bump();
    $this->travel(10)->seconds();
    $this->artisan('queue:work', ['--once' => true, '--queue' => 'low'])->assertSuccessful();

    expect(Cache::get('stats:dashboard')['persons'])->toBe(3)
        ->and(Cache::get('stats:dashboard:meta')['data_version'])->toBe(DataVersion::current());
});

it('recomputes the numbers on the first read of a new business month, with no write and no scheduler', function () {
    $this->travelTo('2026-01-15 10:00:00');
    $service = app(DashboardStatsService::class);
    $first = $service->snapshot();

    $this->travelTo('2026-01-20 10:00:00');
    expect($service->snapshot()['meta']['computed_at'])->toBe($first['meta']['computed_at']);

    $this->travelTo('2026-02-02 10:00:00');
    $second = $service->snapshot();

    expect($first['meta']['month'])->toBe('2026-01')
        ->and($second['meta']['month'])->toBe('2026-02')
        ->and(Cache::get(DashboardStatsService::META_KEY)['month'])->toBe('2026-02');
});

it('treats a stored meta without a month as stale', function () {
    $service = app(DashboardStatsService::class);
    $service->refresh();
    Cache::forever(DashboardStatsService::META_KEY, ['computed_at' => '2020-01-01T00:00:00+00:00', 'data_version' => 1]);

    expect($service->snapshot()['meta'])->toHaveKey('month');
});
