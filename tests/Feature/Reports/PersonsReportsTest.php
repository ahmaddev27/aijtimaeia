<?php

use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;
use App\Enums\IdStatus;
use App\Jobs\RefreshDashboardStatsJob;
use App\Models\Committee;
use App\Models\DataReview;
use App\Models\Governorate;
use App\Models\OrgTask;
use App\Models\Person;
use App\Models\PersonRole;
use App\Models\Region;
use App\Models\Sector;
use App\Models\User;
use App\Repositories\Contracts\PersonReportRepository;
use App\Services\Reports\PersonReportFilters;
use App\Services\Reports\StructureReportService;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    Cache::flush();
    Queue::fake();
});
afterEach(fn () => FakeViteManifest::remove());

function reportUser(string ...$permissions): User
{
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    return User::factory()->create()->givePermissionTo($permissions);
}

/** @return array{governorate: Governorate, sector: Sector, region: Region} */
function structureOf(): array
{
    $governorate = Governorate::factory()->create();
    $sector = Sector::factory()->create(['governorate_id' => $governorate->id]);
    $region = Region::factory()->create(['sector_id' => $sector->id]);

    return compact('governorate', 'sector', 'region');
}

/** @param  array<string, mixed>  $nodes */
function nodeByName(array $nodes, string $name): ?array
{
    foreach ($nodes as $node) {
        if ($node['name'] === $name) {
            return $node;
        }
    }

    return null;
}

it('counts people per governorate, sector and region, with an unspecified node, and the sum equals the people', function () {
    $a = structureOf();
    $b = structureOf();
    Person::factory()->count(3)->create(['governorate_id' => $a['governorate']->id, 'sector_id' => $a['sector']->id, 'region_id' => $a['region']->id]);
    Person::factory()->count(2)->create(['governorate_id' => $b['governorate']->id, 'sector_id' => $b['sector']->id]);
    Person::factory()->create(['governorate_id' => $b['governorate']->id]);
    Person::factory()->count(4)->create();
    Person::factory()->create(['governorate_id' => $a['governorate']->id])->delete();

    $report = app(StructureReportService::class)->report(new PersonReportFilters);

    expect($report['total'])->toBe(Person::query()->count())->toBe(10);
    $first = nodeByName($report['nodes'], $a['governorate']->name);
    expect($first['total'])->toBe(3)
        ->and($first['children'][0]['name'])->toBe($a['sector']->name)
        ->and($first['children'][0]['children'][0]['name'])->toBe($a['region']->name)
        ->and($first['href'])->toContain('governorate_id='.$a['governorate']->id);
    $unspecified = nodeByName($report['nodes'], __('reports_persons.unspecified'));
    expect($unspecified['total'])->toBe(4)->and($unspecified['href'])->toBeNull()
        ->and(last($report['nodes'])['name'])->toBe(__('reports_persons.unspecified'));
    $second = nodeByName($report['nodes'], $b['governorate']->name);
    expect(nodeByName($second['children'], __('reports_persons.unspecified'))['total'])->toBe(1);
});

it('keeps the sum equal to the people under the same filter', function () {
    $a = structureOf();
    $b = structureOf();
    Person::factory()->count(3)->create(['governorate_id' => $a['governorate']->id, 'sector_id' => $a['sector']->id]);
    Person::factory()->count(2)->create(['governorate_id' => $b['governorate']->id, 'sector_id' => $b['sector']->id]);
    $this->actingAs(reportUser('reports.view'));

    $this->get(route('reports.structure', ['governorate_id' => $a['governorate']->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reports/persons/structure')
            ->where('report.total', Person::query()->where('governorate_id', $a['governorate']->id)->count())
            ->where('report.href', fn ($href) => str_contains($href, 'governorate_id='.$a['governorate']->id))
            ->has('options.governorates', 2));
    $this->get(route('reports.structure'))->assertInertia(fn (Assert $page) => $page->where('report.total', 5));
});

it('counts people per task and filters them by governorate', function () {
    $task = OrgTask::factory()->create();
    $a = structureOf();
    Person::factory()->count(2)->create(['org_task_id' => $task->id, 'governorate_id' => $a['governorate']->id]);
    Person::factory()->create(['org_task_id' => $task->id]);
    Person::factory()->create();
    $this->actingAs(reportUser('reports.view'));

    $this->get(route('reports.tasks'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('reports/persons/tasks')->where('report.total', 4)->has('report.nodes', 2));
    $this->get(route('reports.tasks', ['governorate_id' => $a['governorate']->id]))->assertInertia(fn (Assert $page) => $page
        ->where('report.total', 2)->where('report.nodes.0.name', $task->name)->where('report.nodes.0.total', 2)
        ->where('report.nodes.0.href', fn ($href) => str_contains($href, 'org_task_id='.$task->id) && str_contains($href, 'governorate_id=')));
});

it('counts the leadership and allowance lists and the people of each committee', function () {
    $committee = Committee::factory()->create();
    $other = Committee::factory()->create();
    Person::factory()->count(2)->create(['is_leadership' => true]);
    Person::factory()->count(3)->create(['in_allowance_list' => true]);
    $member = Person::factory()->create(['is_leadership' => true]);
    PersonRole::factory()->create(['person_id' => $member->id, 'committee_id' => $committee->id]);
    PersonRole::factory()->create(['person_id' => $member->id, 'committee_id' => $committee->id]);
    PersonRole::factory()->create(['committee_id' => $committee->id]);
    PersonRole::factory()->create(['committee_id' => $other->id]);
    $gone = Person::factory()->create();
    PersonRole::factory()->create(['person_id' => $gone->id, 'committee_id' => $other->id]);
    $gone->delete();
    $this->actingAs(reportUser('reports.view'));

    $this->get(route('reports.lists'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('reports/persons/lists')
        ->where('report.leadership.total', 3)
        ->where('report.leadership.href', fn ($href) => str_contains($href, 'is_leadership=1'))
        ->where('report.allowance.total', 3)
        ->has('report.committees', 2)
        ->where('report.committees', fn ($rows) => collect($rows)->firstWhere('name', $committee->name)['total'] === 2
            && collect($rows)->firstWhere('name', $other->name)['total'] === 1));
    $this->get(route('reports.lists', ['list' => 'allowance']))->assertInertia(fn (Assert $page) => $page
        ->where('report.leadership', null)->where('report.allowance.total', 3)->has('report.committees', 0));
    $this->get(route('reports.lists', ['committee_id' => $committee->id]))->assertInertia(fn (Assert $page) => $page
        ->where('report.leadership', null)->where('report.allowance', null)->has('report.committees', 1));
});

it('reports ID statuses, review items by type and status, and the unlinked values', function () {
    $a = structureOf();
    Person::factory()->count(2)->create(['governorate_id' => $a['governorate']->id, 'sector_id' => $a['sector']->id, 'region_id' => $a['region']->id]);
    Person::factory()->create(['id_status' => IdStatus::Missing, 'governorate_id' => $a['governorate']->id]);
    Person::factory()->create(['id_status' => IdStatus::InvalidFormat]);
    DataReview::factory()->count(2)->create(['type' => DataReviewType::NameConflict, 'status' => DataReviewStatus::Open]);
    DataReview::factory()->create(['type' => DataReviewType::NameConflict, 'status' => DataReviewStatus::Resolved]);
    DataReview::factory()->create(['type' => DataReviewType::LookupUnresolved, 'status' => DataReviewStatus::Open]);
    $this->actingAs(reportUser('reports.view', 'data_review.manage'));

    $this->get(route('reports.quality'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('reports/persons/quality')
        ->where('report.id_statuses', fn ($rows) => collect($rows)->pluck('total', 'value')->all() === ['valid' => 2, 'invalid_checksum' => 0, 'invalid_format' => 1, 'missing' => 1])
        ->where('report.id_statuses', fn ($rows) => collect($rows)->firstWhere('value', 'valid')['href'] === null
            && str_contains(collect($rows)->firstWhere('value', 'missing')['href'], 'id_status=missing'))
        ->where('report.reviews', function ($rows) {
            $conflict = collect($rows)->firstWhere('value', 'name_conflict');

            return $conflict['total'] === 3
                && collect($conflict['statuses'])->pluck('total', 'value')->all() === ['open' => 2, 'resolved' => 1, 'dismissed' => 0]
                && str_contains($conflict['statuses'][0]['href'], 'admin/data-reviews');
        })
        ->where('report.unlinked', fn ($rows) => collect($rows)->pluck('total', 'value')->all() === ['governorate' => 1, 'sector' => 2, 'region' => 2, 'org_task' => 4]));
});

it('filters the quality report by review type and status', function () {
    DataReview::factory()->create(['type' => DataReviewType::NameConflict, 'status' => DataReviewStatus::Open]);
    DataReview::factory()->create(['type' => DataReviewType::PhoneConflict, 'status' => DataReviewStatus::Resolved]);
    $this->actingAs(reportUser('reports.view', 'data_review.manage'));

    $this->get(route('reports.quality', ['type' => 'phone_conflict', 'status' => 'resolved']))->assertInertia(fn (Assert $page) => $page
        ->has('report.reviews', 1)->where('report.reviews.0.value', 'phone_conflict')->where('report.reviews.0.total', 1)
        ->has('report.reviews.0.statuses', 1));
});

it('counts a review item with no person only without a governorate filter', function () {
    $governorate = Governorate::factory()->create();
    $person = Person::factory()->create(['governorate_id' => $governorate->id]);
    DataReview::factory()->create(['type' => DataReviewType::NameConflict, 'status' => DataReviewStatus::Open, 'person_id' => null]);
    DataReview::factory()->create(['type' => DataReviewType::NameConflict, 'status' => DataReviewStatus::Open, 'person_id' => $person->id]);
    $this->actingAs(reportUser('reports.view', 'data_review.manage'));
    $total = fn (Assert $page, int $expected) => $page->where('report.reviews', fn ($rows) => collect($rows)->firstWhere('value', 'name_conflict')['total'] === $expected);

    $this->get(route('reports.quality'))->assertInertia(fn (Assert $page) => $total($page, 2)->has('report.reviews_note'));
    $this->get(route('reports.quality', ['governorate_id' => $governorate->id]))->assertInertia(fn (Assert $page) => $total($page, 1));
});

it('makes the cached numbers stale when the data version changes', function () {
    $this->actingAs(reportUser('reports.view'));
    Person::factory()->count(2)->create();

    $this->get(route('reports.tasks'))->assertInertia(fn (Assert $page) => $page->where('report.total', 2));
    Person::factory()->create();
    $this->get(route('reports.tasks'))->assertInertia(fn (Assert $page) => $page->where('report.total', 2));

    DataVersion::bump();
    $this->get(route('reports.tasks'))->assertInertia(fn (Assert $page) => $page->where('report.total', 3));
    Queue::assertPushed(RefreshDashboardStatsJob::class);
});

it('answers 403 to the quality report unless the user holds both permissions', function (array $permissions, int $status) {
    $this->actingAs(reportUser(...$permissions))->get(route('reports.quality'))->assertStatus($status);
})->with([
    'no permission' => [[], 403],
    'reports.view only' => [['reports.view'], 403],
    'data_review.manage only' => [['data_review.manage'], 403],
    'both' => [['reports.view', 'data_review.manage'], 200],
]);

it('answers 403 to the other persons reports without reports.view', function (string $route) {
    $this->actingAs(User::factory()->create())->get(route($route))->assertForbidden();
})->with(['reports.structure', 'reports.tasks', 'reports.lists']);

it('rejects an unknown review type', function () {
    $this->actingAs(reportUser('reports.view', 'data_review.manage'))
        ->get(route('reports.quality', ['type' => 'nope']))->assertSessionHasErrors('type');
});

it('counts the unlinked people of one governorate, with a non-zero governorate row', function () {
    $a = structureOf();
    $other = Governorate::factory()->create();
    Person::factory()->create(['governorate_id' => $a['governorate']->id, 'sector_id' => $a['sector']->id, 'region_id' => $a['region']->id]);
    Person::factory()->create(['governorate_id' => $a['governorate']->id, 'sector_id' => null, 'region_id' => null]);
    Person::factory()->create(['governorate_id' => $a['governorate']->id, 'sector_id' => $a['sector']->id, 'region_id' => null]);
    Person::factory()->create(['governorate_id' => $other->id, 'sector_id' => null, 'region_id' => null]);
    $deleted = Person::factory()->create(['governorate_id' => $a['governorate']->id, 'sector_id' => null, 'region_id' => null]);
    $deleted->delete();

    $counts = app(PersonReportRepository::class)->unlinkedCounts($a['governorate']->id);

    expect($counts['governorate'])->toBe(2)->and($counts['sector'])->toBe(1)->and($counts['region'])->toBe(2);
});

it('leaves the review items of soft-deleted people out, with or without a governorate', function () {
    $governorate = Governorate::factory()->create();
    $active = Person::factory()->create(['governorate_id' => $governorate->id]);
    $gone = Person::factory()->create(['governorate_id' => $governorate->id]);
    DataReview::factory()->create(['person_id' => $active->id, 'type' => DataReviewType::NameConflict, 'status' => DataReviewStatus::Open]);
    DataReview::factory()->create(['person_id' => $gone->id, 'type' => DataReviewType::NameConflict, 'status' => DataReviewStatus::Open]);
    DataReview::factory()->create(['person_id' => null, 'type' => DataReviewType::NameConflict, 'status' => DataReviewStatus::Open]);
    $gone->delete();
    $repository = app(PersonReportRepository::class);

    expect($repository->reviewCounts(null, null, null)[0]['total'])->toBe(2)
        ->and($repository->reviewCounts($governorate->id, null, null)[0]['total'])->toBe(1);
});
