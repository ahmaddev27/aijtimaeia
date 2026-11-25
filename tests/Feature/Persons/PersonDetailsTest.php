<?php

use App\Enums\AuditLogName;
use App\Enums\IdStatus;
use App\Http\Middleware\HandleInertiaRequests;
use App\Jobs\RecordPersonView;
use App\Models\Governorate;
use App\Models\Person;
use App\Models\PersonRole;
use App\Models\SourceRecord;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Lookups\LookupMapCache;
use App\Services\PermissionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\Support\CommittedData;
use Tests\Support\FakeViteManifest;

// These tests commit their rows (no RefreshDatabase); empty the tables afterwards so the next file does not collide on a random username.
beforeEach(function () {
    FakeViteManifest::install();
    CommittedData::track();
});
afterAll(fn () => CommittedData::purge());
afterEach(fn () => FakeViteManifest::remove());

function detailsViewer(bool $sources = false): User
{
    Permission::findOrCreate('persons.view', 'web');
    Permission::findOrCreate('persons.view_sources', 'web');
    $user = User::factory()->create()->givePermissionTo('persons.view');

    return $sources ? $user->givePermissionTo('persons.view_sources') : $user;
}

function partial(string $props): array
{
    return [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'persons/show',
        'X-Inertia-Partial-Data' => $props,
    ];
}

it('shows the person with id status, review flag and roles', function () {
    $person = Person::factory()->create(['id_status' => IdStatus::InvalidChecksum]);
    PersonRole::factory()->create(['person_id' => $person->id]);

    $this->actingAs(detailsViewer())->get(route('persons.show', $person))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('persons/show')
            ->where('person.id', $person->id)
            ->where('person.id_status.value', 'invalid_checksum')
            ->where('person.needs_review', true)
            ->has('roles', 1)
            ->where('can_view_sources', false)
            ->missing('sources')
            ->loadDeferredProps('history', fn (Assert $p) => $p->has('history.data')));
});

it('sends no-store and returns 404 for a missing person', function () {
    $user = detailsViewer();
    $person = Person::factory()->create();

    $this->actingAs($user)->get(route('persons.show', $person))->assertHeader('Cache-Control', 'no-store, private');
    $this->actingAs($user)->get(route('persons.show', 999999))->assertNotFound();
});

it('refuses a user without persons.view', function () {
    $person = Person::factory()->create();

    $this->actingAs(User::factory()->create())->get(route('persons.show', $person))->assertForbidden();
});

it('queues exactly one view job on low with ids only', function () {
    Queue::fake();
    $user = detailsViewer();
    $person = Person::factory()->create();

    $this->actingAs($user)->get(route('persons.show', $person))->assertOk();

    Queue::assertPushed(RecordPersonView::class, 1);
    Queue::assertPushed(RecordPersonView::class, function (RecordPersonView $job) use ($person, $user) {
        return $job->queue === 'low'
            && $job->personId === $person->id
            && $job->userId === $user->id
            && array_keys(get_object_vars($job)) !== []
            && ! str_contains(serialize($job), $person->full_name);
    });
});

it('does not record a view for a prefetch or a partial reload', function () {
    Queue::fake();
    $user = detailsViewer();
    $person = Person::factory()->create();

    $this->actingAs($user)->withHeaders(['Purpose' => 'prefetch'])->get(route('persons.show', $person))->assertOk();
    $this->actingAs($user)->withHeaders(partial('history'))->get(route('persons.show', $person))->assertOk();

    Queue::assertNothingPushed();
});

it('does not count a prefetch against the details limit', function () {
    Queue::fake();
    $user = detailsViewer();
    $person = Person::factory()->create();
    $this->actingAs($user);

    foreach (range(1, 70) as $i) {
        $this->withHeaders(['Purpose' => 'prefetch'])->get(route('persons.show', $person))->assertOk();
    }
    $this->get(route('persons.show', $person))->assertOk();
});

it('answers 429 over the limit', function () {
    Queue::fake();
    $user = detailsViewer();
    $person = Person::factory()->create();
    $this->actingAs($user);

    foreach (range(1, 60) as $i) {
        $this->get(route('persons.show', $person))->assertOk();
    }
    $this->get(route('persons.show', $person))->assertStatus(429);
    RateLimiter::clear('details');
});

it('hides sources without persons.view_sources and refuses their partial reload', function () {
    $person = Person::factory()->create();
    SourceRecord::factory()->create(['person_id' => $person->id]);
    $user = detailsViewer();

    $this->actingAs($user)->withHeaders(partial('sources'))->get(route('persons.show', $person))->assertForbidden();
});

it('lists sources for a user with persons.view_sources', function () {
    $person = Person::factory()->create();
    SourceRecord::factory()->count(2)->create(['person_id' => $person->id]);

    $this->actingAs(detailsViewer(true))->get(route('persons.show', $person))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can_view_sources', true)
            ->loadDeferredProps('sources', fn (Assert $p) => $p->has('sources.data', 2)->where('sources.has_more', false)));
});

it('pages the change history', function () {
    $person = Person::factory()->create();
    foreach (range(1, 25) as $i) {
        app(AuditLogger::class)->created(AuditLogName::Person, $person, ['address' => "a$i"]);
    }

    $this->actingAs(detailsViewer())->get(route('persons.show', ['person' => $person->id, 'history_page' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps('history', fn (Assert $p) => $p->has('history.data', 5)->where('history.page', 2)->where('history.has_more', false)));
});

it('loads the first page in at most three queries', function () {
    Queue::fake();
    $governorate = Governorate::factory()->create();
    $person = Person::factory()->create(['governorate_id' => $governorate->id]);
    PersonRole::factory()->count(3)->create(['person_id' => $person->id]);
    $user = detailsViewer();
    // Permissions and lookup maps are cached forever in production; warm them as a second request would find them.
    app(PermissionService::class)->namesFor($user);
    $user->can('persons.view');
    $lookups = app(LookupMapCache::class);
    $lookups->governorates();
    $lookups->sectors();
    $lookups->regions();
    $lookups->orgTasks();
    $lookups->committees();
    $this->actingAs($user);

    DB::enableQueryLog();
    $this->get(route('persons.show', $person))->assertOk();

    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(3);
});
