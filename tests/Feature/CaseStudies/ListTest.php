<?php

use App\Enums\Currency;
use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Models\Person;
use App\Models\User;
use App\Services\Lookups\LookupMapCache;
use App\Support\BusinessTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    app(LookupMapCache::class)->forgetAll();
});
afterEach(fn () => FakeViteManifest::remove());

function listViewer(string ...$extra): User
{
    $user = User::factory()->create();

    foreach (['case_studies.view', ...$extra] as $permission) {
        Permission::findOrCreate($permission, 'web');
        $user->givePermissionTo($permission);
    }

    return $user;
}

it('lists studies with each amount next to its own currency and never sums the two', function () {
    CaseStudy::factory()->create(['amount' => 150, 'currency' => Currency::Usd, 'letter_date' => '2026-05-02']);
    CaseStudy::factory()->create(['amount' => 400, 'currency' => Currency::Ils, 'letter_date' => '2026-05-01']);

    $this->actingAs(listViewer())->get(route('case-studies.index'))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $page) => $page
            ->component('case-studies/index')
            ->has('studies.data', 2)
            ->where('studies.total', 2)
            ->where('studies.data.0.amount', '150.00')
            ->where('studies.data.0.currency', 'USD')
            ->where('studies.data.1.amount', '400.00')
            ->where('studies.data.1.currency', 'ILS')
            ->missing('studies.sum')
            ->missing('studies.total_amount'));
});

it('filters by status, currency, governorate and creator', function () {
    $governorate = Governorate::factory()->create(['name' => 'محافظة تجريبية']);
    $creator = User::factory()->create();
    $target = CaseStudy::factory()->rejected()->create([
        'currency' => Currency::Ils, 'governorate_id' => $governorate->id, 'created_by' => $creator->id,
    ]);
    CaseStudy::factory()->count(2)->create();

    $this->actingAs(listViewer())
        ->get(route('case-studies.index', [
            'status' => 'rejected', 'currency' => 'ILS', 'governorate_id' => $governorate->id, 'creator_id' => $creator->id,
        ]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('studies.data', 1)
            ->where('studies.data.0.id', $target->id)
            ->where('studies.data.0.governorate', 'محافظة تجريبية')
            ->where('studies.data.0.creator', $creator->name)
            ->where('studies.data.0.status.label', 'مرفوضة'));
});

it('filters by letter date range, inclusive at both ends', function () {
    CaseStudy::factory()->create(['letter_date' => '2026-02-01']);
    $inside = CaseStudy::factory()->create(['letter_date' => '2026-03-10']);
    $edge = CaseStudy::factory()->create(['letter_date' => '2026-03-31']);
    CaseStudy::factory()->create(['letter_date' => '2026-04-01']);

    $this->actingAs(listViewer())
        ->get(route('case-studies.index', ['date_from' => '2026-03-10', 'date_to' => '2026-03-31', 'sort' => 'id', 'dir' => 'asc']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('studies.data', 2)
            ->where('studies.data.0.id', $inside->id)
            ->where('studies.data.1.id', $edge->id));
});

it('reads an outgoing number alone as the current business year', function () {
    $year = BusinessTime::year();
    $current = CaseStudy::factory()->create(['outgoing_number' => 7, 'outgoing_year' => $year]);
    CaseStudy::factory()->create(['outgoing_number' => 7, 'outgoing_year' => $year - 1]);

    $this->actingAs(listViewer())->get(route('case-studies.index', ['outgoing_number' => '7']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('studies.data', 1)
            ->where('studies.data.0.id', $current->id)
            ->where('filters.outgoing_year', $year));
});

it('matches both the number and the year when a year is given, in Hindi digits too', function () {
    $old = CaseStudy::factory()->create(['outgoing_number' => 7, 'outgoing_year' => 2025]);
    CaseStudy::factory()->create(['outgoing_number' => 7, 'outgoing_year' => BusinessTime::year()]);

    $viewer = listViewer();

    $this->actingAs($viewer)->get(route('case-studies.index', ['outgoing_number' => '٧', 'outgoing_year' => '٢٠٢٥']))
        ->assertInertia(fn (Assert $page) => $page->has('studies.data', 1)->where('studies.data.0.id', $old->id));

    $this->actingAs($viewer)->get(route('case-studies.index', ['outgoing_number' => '7/2025']))
        ->assertInertia(fn (Assert $page) => $page->has('studies.data', 1)->where('studies.data.0.id', $old->id));
});

it('sorts by letter_date or id only and refuses any other column', function () {
    $older = CaseStudy::factory()->create(['letter_date' => '2026-01-05']);
    $newer = CaseStudy::factory()->create(['letter_date' => '2026-06-05']);
    $viewer = listViewer();

    $this->actingAs($viewer)->get(route('case-studies.index', ['sort' => 'letter_date', 'dir' => 'asc']))
        ->assertInertia(fn (Assert $page) => $page->where('studies.data.0.id', $older->id));
    $this->actingAs($viewer)->get(route('case-studies.index'))
        ->assertInertia(fn (Assert $page) => $page->where('studies.data.0.id', $newer->id)->where('sort', 'letter_date')->where('dir', 'desc'));

    foreach (['amount', 'status', 'created_at', 'person_snapshot'] as $column) {
        $this->actingAs($viewer)->getJson(route('case-studies.index', ['sort' => $column]))->assertUnprocessable();
    }
});

it('caps the page size at 200', function () {
    $viewer = listViewer();

    $this->actingAs($viewer)->getJson(route('case-studies.index', ['per_page' => 500]))->assertUnprocessable();

    foreach ([100, 200] as $size) {
        $this->actingAs($viewer)->get(route('case-studies.index', ['per_page' => $size]))
            ->assertInertia(fn (Assert $page) => $page->where('studies.per_page', $size));
    }
});

it('rejects a bad filter', function () {
    $this->actingAs(listViewer())->getJson(route('case-studies.index', ['status' => 'unknown', 'date_from' => 'x']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status', 'date_from']);
});

it('reads a page in a fixed number of queries and never touches the snapshot', function () {
    CaseStudy::factory()->count(30)->create();
    $viewer = listViewer();
    $this->actingAs($viewer)->get(route('case-studies.index'));

    $sql = [];
    DB::listen(function ($query) use (&$sql): void {
        $sql[] = $query->sql;
    });
    $this->actingAs($viewer)->get(route('case-studies.index'))->assertOk();

    $studyQueries = array_filter($sql, fn (string $query): bool => str_contains($query, 'from `case_studies`')
        || str_contains($query, 'from `persons`')
        || str_contains($query, 'from `users` where `id` in'));

    expect(array_filter($sql, fn (string $query): bool => str_contains($query, 'person_snapshot')))->toBeEmpty()
        ->and(count($studyQueries))->toBeLessThanOrEqual(4);
});

it('refuses a user without case_studies.view', function () {
    $this->actingAs(User::factory()->create())->get(route('case-studies.index'))->assertForbidden();
});

it('shows a person only the studies of that person on the details tab', function () {
    $person = Person::factory()->create();
    $mine = CaseStudy::factory()->create(['person_id' => $person->id, 'amount' => 90, 'currency' => Currency::Ils]);
    CaseStudy::factory()->create();

    $viewer = listViewer('persons.view');

    $this->actingAs($viewer)->get(route('persons.show', $person))
        ->assertInertia(fn (Assert $page) => $page
            ->where('can_view_case_studies', true)
            ->loadDeferredProps('case_studies', fn (Assert $p) => $p
                ->has('case_studies', 1)
                ->where('case_studies.0.id', $mine->id)
                ->where('case_studies.0.currency', 'ILS')));
});

it('gives no studies tab data to a user without case_studies.view', function () {
    $person = Person::factory()->create();
    Permission::findOrCreate('persons.view', 'web');
    $viewer = User::factory()->create()->givePermissionTo('persons.view');

    $this->actingAs($viewer)->get(route('persons.show', $person))
        ->assertInertia(fn (Assert $page) => $page->where('can_view_case_studies', false)->missing('case_studies'));
});

it('offers the add button only to a user who can create a study', function (array $extra, bool $canCreate) {
    $this->actingAs(listViewer(...$extra))->get(route('case-studies.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('case-studies/index')
            ->where('can.create', $canCreate));
})->with([
    'with case_studies.create' => [['case_studies.create'], true],
    'view only' => [[], false],
]);

it('still refuses the create page to a list viewer without case_studies.create', function () {
    $this->actingAs(listViewer())->get(route('case-studies.create'))->assertForbidden();
});
