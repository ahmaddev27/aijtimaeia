<?php

use App\Enums\AuditLogName;
use App\Enums\RoleSource;
use App\Models\OrgTask;
use App\Models\Person;
use App\Models\PersonRole;
use App\Models\User;
use App\Services\Export\Definitions\PersonsExport;
use App\Services\Export\PersonExportColumns;
use App\Services\Import\RoleBuilder;
use App\Services\Lookups\LookupMapCache;
use App\Services\Search\PersonSearchCriteria;
use App\Services\Search\PersonSearchFilters;
use App\Services\Search\SearchQuery;
use App\Support\CouncilMembership;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['cache.default' => 'array']);
    FakeViteManifest::install();
});

afterEach(fn () => FakeViteManifest::remove());

function personWithCouncilRole(?OrgTask $task = null, array $attributes = []): Person
{
    $person = Person::factory()->create(['org_task_id' => $task?->id] + $attributes);
    PersonRole::factory()->create([
        'person_id' => $person->id,
        'source' => RoleSource::Councils,
        'title' => CouncilMembership::TITLE,
        'title_normalized' => RoleBuilder::normalizeTitle(CouncilMembership::TITLE),
    ]);

    return $person;
}

function councilViewer(): User
{
    Permission::findOrCreate('persons.view', 'web');

    return User::factory()->create()->givePermissionTo('persons.view');
}

function councilFillAudits(): int
{
    return Activity::query()->where('log_name', AuditLogName::Person->value)->where('subject_type', (new Person)->getMorphClass())->count();
}

it('only counts without --apply', function () {
    $person = personWithCouncilRole();
    $version = DataVersion::current();

    $this->artisan('persons:fill-council-task')
        ->expectsOutput('تشغيل تجريبي: لم يُكتب شيء.')
        ->expectsOutput('أعضاء مجالس بلا مهمة: 1')
        ->expectsOutput('ستُنشأ المهمة: نعم')
        ->assertSuccessful();

    expect($person->refresh()->org_task_id)->toBeNull()
        ->and(OrgTask::query()->count())->toBe(0)
        ->and(councilFillAudits())->toBe(0)
        ->and(DataVersion::current())->toBe($version);
});

it('creates the task and gives it to the living council members who have none', function () {
    $other = OrgTask::factory()->create();
    $empty = personWithCouncilRole();
    $tasked = personWithCouncilRole($other);
    $deleted = personWithCouncilRole();
    $deleted->delete();
    $outsider = Person::factory()->create();
    app(LookupMapCache::class)->orgTasks();
    $version = DataVersion::current();

    $this->artisan('persons:fill-council-task --apply')
        ->expectsOutput('أعضاء مجالس أُعطوا المهمة: 1')
        ->expectsOutput('أعضاء مجالس لهم مهمة أخرى (لا تتغيّر): 1')
        ->assertSuccessful();

    $task = OrgTask::query()->where('name', CouncilMembership::TITLE)->sole();
    expect($empty->refresh()->org_task_id)->toBe($task->id)
        ->and($tasked->refresh()->org_task_id)->toBe($other->id)
        ->and($outsider->refresh()->org_task_id)->toBeNull()
        ->and(Person::withTrashed()->find($deleted->id)->org_task_id)->toBeNull()
        ->and(app(LookupMapCache::class)->orgTasks())->toHaveKey($task->id)
        ->and(councilFillAudits())->toBe(1)
        ->and(DataVersion::current())->toBeGreaterThan($version);
});

it('reuses the task and changes nothing on a second run', function () {
    $task = OrgTask::factory()->create(['name' => CouncilMembership::TITLE]);
    $person = personWithCouncilRole();

    $this->artisan('persons:fill-council-task --apply')->assertSuccessful();
    $this->artisan('persons:fill-council-task --apply')->expectsOutput('أعضاء مجالس أُعطوا المهمة: 0')->assertSuccessful();

    expect($person->refresh()->org_task_id)->toBe($task->id)
        ->and(OrgTask::query()->count())->toBe(1)
        ->and(councilFillAudits())->toBe(1);
});

it('refuses to run while an import or a merge holds the lock', function () {
    $person = personWithCouncilRole();
    Cache::lock('persons-import', 60)->get();

    $this->artisan('persons:fill-council-task --apply')->assertFailed();

    expect($person->refresh()->org_task_id)->toBeNull();
});

it('shows the membership next to another task, and never twice', function () {
    $other = OrgTask::factory()->create(['name' => 'أمين سر']);
    $council = OrgTask::factory()->create(['name' => CouncilMembership::TITLE]);
    $both = personWithCouncilRole($other);
    $same = personWithCouncilRole($council);
    $viewer = councilViewer();

    foreach ([[$both, 'أمين سر، '.CouncilMembership::TITLE], [$same, CouncilMembership::TITLE]] as [$person, $label]) {
        $this->actingAs($viewer)->get(route('persons.show', $person->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('person.org_task', $label));
    }

    $rows = $this->actingAs($viewer)->get(route('persons.index', ['org_task_id' => $other->id]))
        ->viewData('page')['props']['results']['data'];
    expect(array_column($rows, 'org_task'))->toBe(['أمين سر، '.CouncilMembership::TITLE]);
});

it('filters the council task by the task and by the membership role', function () {
    $other = OrgTask::factory()->create();
    $council = OrgTask::factory()->create(['name' => CouncilMembership::TITLE]);
    $byTask = Person::factory()->create(['org_task_id' => $council->id]);
    $byRole = personWithCouncilRole($other);
    $both = personWithCouncilRole($council);
    Person::factory()->create(['org_task_id' => $other->id]);

    $results = $this->actingAs(councilViewer())->get(route('persons.index', ['org_task_id' => $council->id]))
        ->viewData('page')['props']['results'];

    expect($results['total'])->toBe(3)
        ->and(array_column($results['data'], 'id'))->toEqualCanonicalizing([$byTask->id, $byRole->id, $both->id]);
});

it('writes both in the structure export', function () {
    $other = OrgTask::factory()->create(['name' => 'أمين سر']);
    personWithCouncilRole($other);
    $export = app(PersonsExport::class);
    $criteria = $export->forSearch(
        new PersonSearchCriteria(SearchQuery::none(), new PersonSearchFilters(orgTaskId: $other->id)),
        PersonExportColumns::for(null, app(LookupMapCache::class)),
    );

    $rows = iterator_to_array($export->rows($criteria), false);

    expect($rows)->toHaveCount(1)
        ->and($rows[0])->toContain('أمين سر، '.CouncilMembership::TITLE);
});
