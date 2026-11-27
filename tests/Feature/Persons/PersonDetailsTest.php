<?php

use App\Enums\AuditLogName;
use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;
use App\Enums\IdStatus;
use App\Http\Middleware\HandleInertiaRequests;
use App\Jobs\RecordPersonView;
use App\Models\DataReview;
use App\Models\Governorate;
use App\Models\Person;
use App\Models\PersonRole;
use App\Models\SourceRecord;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Lookups\LookupMapCache;
use App\Services\PermissionService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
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

function viewRows(int $personId): int
{
    return Activity::query()->where('log_name', AuditLogName::PersonView->value)->where('subject_id', $personId)->count();
}

it('audits a prefetch like any other request for the person, because headers are not trusted', function () {
    $user = detailsViewer();
    $person = Person::factory()->create();

    $this->actingAs($user)->withHeaders(['Purpose' => 'prefetch'])->get(route('persons.show', $person))->assertOk();
    expect(viewRows($person->id))->toBe(1);

    $other = Person::factory()->create();
    $this->withHeaders(['Sec-Purpose' => 'prefetch'])->get(route('persons.show', $other))->assertOk();
    expect(viewRows($other->id))->toBe(1);
});

it('audits a partial reload that returns the person, whatever the header says', function () {
    $user = detailsViewer();
    $person = Person::factory()->create();

    $this->actingAs($user)->withHeaders(partial('person,not_a_real_prop'))->get(route('persons.show', $person))->assertOk();

    expect(viewRows($person->id))->toBe(1);
});

it('writes no view for a partial reload that asks only for history, sources or case studies', function () {
    $user = detailsViewer(sources: true);
    $person = Person::factory()->create();
    $this->actingAs($user);

    foreach (['history', 'sources', 'case_studies'] as $prop) {
        $this->withHeaders(partial($prop))->get(route('persons.show', $person))->assertOk();
    }

    expect(viewRows($person->id))->toBe(0);
});

it('writes one view for two opens within five minutes and another after the window', function () {
    $user = detailsViewer();
    $person = Person::factory()->create();
    $this->actingAs($user);

    $this->withHeaders(['Purpose' => 'prefetch'])->get(route('persons.show', $person))->assertOk();
    $this->get(route('persons.show', $person))->assertOk();
    expect(viewRows($person->id))->toBe(1);

    $this->travel(6)->minutes();
    $this->get(route('persons.show', $person))->assertOk();
    expect(viewRows($person->id))->toBe(2);
});

it('keeps the dedupe per user and per person, with ids only in the cache key', function () {
    $first = detailsViewer();
    $second = User::factory()->create()->givePermissionTo('persons.view');
    $person = Person::factory()->create();

    $this->actingAs($first)->get(route('persons.show', $person))->assertOk();
    $this->actingAs($second)->get(route('persons.show', $person))->assertOk();

    expect(viewRows($person->id))->toBe(2)
        ->and(Cache::has("person-view:{$first->id}:{$person->id}"))->toBeTrue();
});

it('counts a prefetch against the details limit and answers 429 after 120', function () {
    Queue::fake();
    $user = detailsViewer();
    $person = Person::factory()->create();
    $this->actingAs($user);

    foreach (range(1, 120) as $i) {
        $this->withHeaders(['Purpose' => 'prefetch'])->get(route('persons.show', $person))->assertOk();
    }
    $this->withHeaders(['Purpose' => 'prefetch'])->get(route('persons.show', $person))->assertStatus(429);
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

it('says why the person needs review: open types with counts, and the ID status', function () {
    $person = Person::factory()->create(['id_status' => IdStatus::InvalidChecksum]);
    DataReview::factory()->count(2)->create(['person_id' => $person->id, 'type' => DataReviewType::NameConflict]);
    DataReview::factory()->create(['person_id' => $person->id, 'type' => DataReviewType::PhoneConflict]);
    DataReview::factory()->create(['person_id' => $person->id, 'type' => DataReviewType::SectorConflict, 'status' => DataReviewStatus::Resolved]);

    $this->actingAs(detailsViewer())->get(route('persons.show', $person))
        ->assertInertia(fn (Assert $page) => $page
            ->where('person.needs_review', true)
            ->has('person.review_reasons', 3)
            ->where('person.review_reasons.0.type', 'id_status')
            ->where('person.review_reasons.1', ['type' => 'name_conflict', 'label' => DataReviewType::NameConflict->label(), 'count' => 2])
            ->where('person.review_reasons.2.type', 'phone_conflict'));
});

it('has no reasons for a person without open reviews and a valid ID', function () {
    $person = Person::factory()->create(['id_status' => IdStatus::Valid]);

    $this->actingAs(detailsViewer())->get(route('persons.show', $person))
        ->assertInertia(fn (Assert $page) => $page->where('person.needs_review', false)->where('person.review_reasons', []));
});

it('never sends the conflicting values with the reasons', function () {
    $person = Person::factory()->create();
    DataReview::factory()->create([
        'person_id' => $person->id, 'existing_value' => 'قيمة-حالية-سرية', 'incoming_value' => 'قيمة-واردة-سرية',
    ]);

    $html = $this->actingAs(detailsViewer())->get(route('persons.show', $person))->assertOk()->getContent();

    expect($html)->not->toContain('قيمة-حالية-سرية')->not->toContain('قيمة-واردة-سرية');
});

it('offers the review link only with data_review.manage', function () {
    Permission::findOrCreate('data_review.manage', 'web');
    $person = Person::factory()->create();

    $this->actingAs(detailsViewer())->get(route('persons.show', $person))
        ->assertInertia(fn (Assert $page) => $page->where('can_manage_reviews', false));
    $this->actingAs(detailsViewer()->givePermissionTo('data_review.manage'))->get(route('persons.show', $person))
        ->assertInertia(fn (Assert $page) => $page->where('can_manage_reviews', true));
});

it('shows the history in Arabic: labels, enum names, dates, yes/no and lookup names', function () {
    $governorate = Governorate::factory()->create(['name' => 'محافظة تجريبية']);
    $person = Person::factory()->create();
    app(AuditLogger::class)->updated(AuditLogName::Person, $person,
        ['marital_status' => 'single', 'birth_date' => '1990-05-17', 'is_verified' => false, 'governorate_id' => null, 'national_id_raw' => null],
        ['marital_status' => 'widowed', 'birth_date' => '1991-06-18', 'is_verified' => true, 'governorate_id' => $governorate->id, 'national_id_raw' => '123'],
    );

    $this->actingAs(detailsViewer())->get(route('persons.show', $person))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps('history', fn (Assert $p) => $p
            ->where('history.data.0.changes', function ($changes) use ($governorate) {
                $byField = collect($changes)->keyBy('field');

                return $byField['الحالة الاجتماعية']['new'] === 'أرمل/ة'
                    && $byField['الحالة الاجتماعية']['old'] === 'أعزب/آنسة'
                    && $byField['تاريخ الميلاد']['new'] === '18-06-1991'
                    && $byField['التحقق']['old'] === 'لا' && $byField['التحقق']['new'] === 'نعم'
                    && $byField['المحافظة']['old'] === '—' && $byField['المحافظة']['new'] === $governorate->name
                    && $byField->has('رقم الهوية كما أُدخل')
                    && ! $byField->has('marital_status');
            })));
});
