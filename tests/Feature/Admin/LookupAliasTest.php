<?php

use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;
use App\Jobs\ApplyLookupAliasJob;
use App\Models\Committee;
use App\Models\DataReview;
use App\Models\Governorate;
use App\Models\LookupAlias;
use App\Models\OrgTask;
use App\Models\Person;
use App\Models\PersonRole;
use App\Models\Region;
use App\Models\Sector;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Lookups\LookupAliasApplier;
use App\Services\Lookups\LookupAliasService;
use App\Services\Lookups\LookupChangeNotifier;
use App\Support\ArabicNormalizer;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

function aliasManager(): User
{
    Permission::findOrCreate('lookups.manage', 'web');

    return User::factory()->create()->givePermissionTo('lookups.manage');
}

/** An open "unresolved value" review for a person, as the import leaves it. */
function unresolved(Person $person, string $field, string $raw, string $source = 'main'): DataReview
{
    return DataReview::factory()->create([
        'type' => DataReviewType::LookupUnresolved,
        'person_id' => $person->id,
        'field' => $field,
        'incoming_value' => $raw,
        'incoming_source' => $source,
    ]);
}

function runApply(LookupAlias $alias): void
{
    (new ApplyLookupAliasJob($alias->id))->handle(
        app(LookupAliasApplier::class),
        app(LookupAliasService::class),
        app(LookupChangeNotifier::class),
        app(AuditLogger::class),
    );
}

it('creates an alias and queues the apply job on the low queue after the commit', function () {
    Queue::fake();
    $task = OrgTask::factory()->create();

    $this->actingAs(aliasManager())
        ->post(route('admin.lookups.aliases.store'), ['type' => 'org_task', 'alias' => 'مراة', 'target_id' => $task->id])
        ->assertRedirect();

    $alias = LookupAlias::query()->firstOrFail();
    expect($alias->scope_id)->toBe(0)->and($alias->alias_normalized)->toBe(ArabicNormalizer::forSearch('مراة'));
    Queue::assertPushedOn('low', ApplyLookupAliasJob::class, fn (ApplyLookupAliasJob $job) => $job->aliasId === $alias->id);
});

it('declares tries and backoff and carries ids only', function () {
    $job = new ApplyLookupAliasJob(7);

    expect($job->tries)->toBeGreaterThan(1)->and($job->backoff)->not->toBeEmpty()->and($job->queue)->toBe('low')
        ->and(array_keys(get_object_vars($job)))->not->toContain('alias');
});

it('rejects a duplicate alias for the same type and scope but allows a global one next to a scoped one', function () {
    $gov = Governorate::factory()->create();
    $target = Sector::factory()->create(['governorate_id' => $gov->id]);
    Queue::fake();
    $this->actingAs(aliasManager());

    $this->postJson(route('admin.lookups.aliases.store'), ['type' => 'sector', 'scope_id' => $gov->id, 'alias' => 'وسط', 'target_id' => $target->id])->assertRedirect();
    $this->postJson(route('admin.lookups.aliases.store'), ['type' => 'sector', 'scope_id' => $gov->id, 'alias' => ' وسط ', 'target_id' => $target->id])
        ->assertUnprocessable()
        ->assertJsonPath('errors.alias.0', fn (string $m) => str_contains($m, 'لا تُربط بقيمتين'));
    $this->postJson(route('admin.lookups.aliases.store'), ['type' => 'sector', 'scope_id' => 0, 'alias' => 'وسط', 'target_id' => $target->id])->assertRedirect();

    expect(LookupAlias::query()->count())->toBe(2);
});

it('validates the target and scope in the service, without a foreign key', function (array $payload, string $field) {
    $gov = Governorate::factory()->create();
    $sector = Sector::factory()->create(['governorate_id' => $gov->id]);
    $otherSector = Sector::factory()->create();
    $this->actingAs(aliasManager());

    $payload = array_map(fn ($v) => $v === ':sector' ? $sector->id : ($v === ':gov' ? $gov->id : ($v === ':other' ? $otherSector->id : $v)), $payload);

    $this->postJson(route('admin.lookups.aliases.store'), $payload + ['alias' => 'ب'])->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'missing target' => [['type' => 'sector', 'scope_id' => 0, 'target_id' => 999999], 'target_id'],
    'target of another scope' => [['type' => 'sector', 'scope_id' => ':gov', 'target_id' => ':other'], 'target_id'],
    'scope that does not exist' => [['type' => 'sector', 'scope_id' => 999999, 'target_id' => ':sector'], 'scope_id'],
    'scope on a flat type' => [['type' => 'org_task', 'scope_id' => 3, 'target_id' => 1], 'scope_id'],
    'unknown type' => [['type' => 'person', 'scope_id' => 0, 'target_id' => 1], 'type'],
]);

it('applies an alias to the matching people and resolves their reviews', function () {
    $task = OrgTask::factory()->create();
    $match = Person::factory()->create();
    $spelledDifferently = Person::factory()->create();
    $other = Person::factory()->create();
    $already = Person::factory()->create(['org_task_id' => OrgTask::factory()]);
    $r1 = unresolved($match, 'org_task', 'مراة');
    unresolved($spelledDifferently, 'org_task', 'مرأة ');
    unresolved($other, 'org_task', 'شيء آخر');
    unresolved($already, 'org_task', 'مراة');
    $alias = LookupAlias::factory()->create(['type' => 'org_task', 'alias' => 'مراة', 'target_id' => $task->id]);
    $before = DataVersion::current();
    $searchName = $match->search_name;

    runApply($alias);

    expect($match->fresh()->org_task_id)->toBe($task->id)
        ->and($match->fresh()->search_name)->toBe($searchName)
        ->and($spelledDifferently->fresh()->org_task_id)->toBe($alias->alias_normalized === ArabicNormalizer::forSearch('مرأة') ? $task->id : null)
        ->and($other->fresh()->org_task_id)->toBeNull()
        ->and($already->fresh()->org_task_id)->not->toBe($task->id)
        ->and($r1->fresh()->status)->toBe(DataReviewStatus::Resolved)
        ->and(DataVersion::current())->toBeGreaterThan($before);
});

it('applies a scoped sector alias only inside its governorate and fills the governorate', function () {
    $khan = Governorate::factory()->create();
    $gaza = Governorate::factory()->create();
    $target = Sector::factory()->create(['governorate_id' => $khan->id]);
    $inScope = Person::factory()->create(['governorate_id' => $khan->id]);
    $outOfScope = Person::factory()->create(['governorate_id' => $gaza->id]);
    $unknown = Person::factory()->create(['governorate_id' => null]);
    foreach ([$inScope, $outOfScope, $unknown] as $person) {
        unresolved($person, 'sector', 'وسط');
    }
    $alias = LookupAlias::factory()->create(['type' => 'sector', 'scope_id' => $khan->id, 'alias' => 'وسط', 'target_id' => $target->id]);

    runApply($alias);

    expect($inScope->fresh()->sector_id)->toBe($target->id)
        ->and($outOfScope->fresh()->sector_id)->toBeNull()
        ->and($unknown->fresh()->sector_id)->toBeNull();
});

it('fills the sector and governorate of a person when a region alias is applied', function () {
    $region = Region::factory()->create();
    $sector = Sector::query()->findOrFail($region->sector_id);
    $person = Person::factory()->create();
    unresolved($person, 'region', 'ابو عين');
    $alias = LookupAlias::factory()->create(['type' => 'region', 'scope_id' => 0, 'alias' => 'أبو عين', 'target_id' => $region->id]);

    runApply($alias);

    $fresh = $person->fresh();
    expect($fresh->region_id)->toBe($region->id)->and($fresh->sector_id)->toBe($sector->id)->and($fresh->governorate_id)->toBe($sector->governorate_id);
});

it('does not overwrite a conflicting governorate when applying a region alias', function () {
    $region = Region::factory()->create();
    $person = Person::factory()->create(['governorate_id' => Governorate::factory()]);
    unresolved($person, 'region', 'كتابة');
    $alias = LookupAlias::factory()->create(['type' => 'region', 'scope_id' => 0, 'alias' => 'كتابة', 'target_id' => $region->id]);

    runApply($alias);

    expect($person->fresh()->region_id)->toBeNull();
});

it('adds a committee role when a committee alias is applied', function () {
    $committee = Committee::factory()->create();
    $person = Person::factory()->create();
    unresolved($person, 'committee', 'لجنه', 'leadership');
    $alias = LookupAlias::factory()->create(['type' => 'committee', 'alias' => 'لجنه', 'target_id' => $committee->id]);

    runApply($alias);
    runApply($alias);

    $roles = PersonRole::query()->where('person_id', $person->id)->get();
    expect($roles)->toHaveCount(1)->and($roles->first()->committee_id)->toBe($committee->id)->and($roles->first()->source->value)->toBe('leadership');
});

it('works through more than one batch of reviews', function () {
    $task = OrgTask::factory()->create();
    $first = Person::factory()->create();
    $last = Person::factory()->create();
    unresolved($first, 'org_task', 'تكرار');
    $review = unresolved($last, 'org_task', 'تكرار');
    DataReview::query()->whereKey($review->id)->update(['id' => $review->id + 2500]);
    $alias = LookupAlias::factory()->create(['type' => 'org_task', 'alias' => 'تكرار', 'target_id' => $task->id]);

    runApply($alias);

    expect($first->fresh()->org_task_id)->toBe($task->id)->and($last->fresh()->org_task_id)->toBe($task->id);
});

it('deletes an alias and applies one on demand', function () {
    Queue::fake();
    $alias = LookupAlias::factory()->create();
    $this->actingAs(aliasManager());

    $this->post(route('admin.lookups.aliases.apply', $alias->id))->assertRedirect();
    Queue::assertPushedOn('low', ApplyLookupAliasJob::class);

    $this->delete(route('admin.lookups.aliases.destroy', $alias->id))->assertRedirect();
    expect(LookupAlias::query()->count())->toBe(0);
});

it('writes lookup audit entries for create, update, delete and alias changes', function () {
    Queue::fake();
    $this->actingAs(aliasManager());

    $this->post(route('admin.lookups.store', ['type' => 'committee']), ['name' => 'لجنة التدقيق']);
    $committee = Committee::query()->firstOrFail();
    $this->put(route('admin.lookups.update', ['type' => 'committee', 'id' => $committee->id]), ['name' => 'لجنة التدقيق', 'is_active' => false]);
    $this->post(route('admin.lookups.aliases.store'), ['type' => 'committee', 'alias' => 'تدقيق', 'target_id' => $committee->id]);
    $alias = LookupAlias::query()->firstOrFail();
    $this->delete(route('admin.lookups.aliases.destroy', $alias->id));
    $this->delete(route('admin.lookups.destroy', ['type' => 'committee', 'id' => $committee->id]));

    expect(Activity::query()->where('log_name', 'lookup')->orderBy('id')->pluck('event')->all())
        ->toBe(['created', 'updated', 'created', 'deleted', 'deleted']);
});

it('records the end of an apply run in the audit log with counts only', function () {
    $alias = LookupAlias::factory()->create();

    runApply($alias);

    $entry = Activity::query()->where('log_name', 'lookup')->where('event', 'finished')->firstOrFail();
    expect($entry->properties->get('applied'))->toBe(0);
});
