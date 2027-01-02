<?php

use App\Enums\RoleSource;
use App\Models\OrgTask;
use App\Repositories\Contracts\CouncilMemberRepository;
use App\Services\Import\RoleBuilder;
use App\Services\Lookups\LookupMapCache;
use App\Services\PersonSearchService;
use App\Services\Search\PersonSearchCriteria;
use App\Services\Search\PersonSearchFilters;
use App\Services\Search\SearchQuery;
use App\Support\CouncilMembership;
use Database\Seeders\PerformanceSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\CommittedData;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

// DATA_MODEL 7: the council task filter and the fill command read person_roles by idx_person_roles_source_title.
beforeEach(function () {
    CommittedData::track();
    config(['cache.default' => 'array']);

    if (DB::table('persons')->count() === 0) {
        (new PerformanceSeeder)->withCount(6000)->run();
    }

    $this->task = OrgTask::query()->firstWhere('name', CouncilMembership::TITLE)
        ?? OrgTask::factory()->create(['name' => CouncilMembership::TITLE]);
    $now = now();
    DB::table('person_roles')->insertOrIgnore(DB::table('persons')->orderBy('id')->limit(150)->pluck('id')->map(fn (int $id): array => [
        'person_id' => $id, 'source' => RoleSource::Councils->value, 'title' => CouncilMembership::TITLE,
        'title_normalized' => RoleBuilder::normalizeTitle(CouncilMembership::TITLE), 'created_at' => $now, 'updated_at' => $now,
    ])->all());
    DB::statement('ANALYZE TABLE persons, person_roles');
    app(LookupMapCache::class)->forgetAll();
});

afterAll(fn () => CommittedData::purge());

it('filters by the council task without a full scan', function () {
    $criteria = new PersonSearchCriteria(SearchQuery::none(), new PersonSearchFilters(orgTaskId: $this->task->id));
    $statements = array_values(array_filter(
        $this->sentQueries(fn () => app(PersonSearchService::class)->search($criteria)),
        fn (array $entry): bool => str_contains($entry['query'], 'council_task'),
    ));

    expect($statements)->not->toBeEmpty();

    foreach ($statements as $entry) {
        $this->assertNoFullScan($entry['query'], $entry['bindings']);
        $this->assertUsesIndex($entry['query'], 'idx_person_roles_source_title', $entry['bindings']);
    }
});

it('finds the members of the fill command without a full scan', function () {
    $members = app(CouncilMemberRepository::class);
    $statements = $this->sentQueries(function () use ($members) {
        $members->countWithoutTask();
        $members->countWithOtherTask($this->task->id);
        DB::transaction(fn () => $members->lockWithoutTask(0, 500));
        $members->titlesOf([1, 2, 3]);
    });

    foreach (array_filter($statements, fn (array $entry): bool => str_starts_with($entry['query'], 'select')) as $entry) {
        $this->assertNoFullScan($entry['query'], $entry['bindings']);
    }
});
