<?php

use App\Models\Person;
use App\Repositories\Contracts\PersonSearchRepository;
use App\Services\Search\PersonSearchCriteria;
use App\Services\Search\PersonSearchFilters;
use App\Services\Search\SearchQuery;
use Database\Seeders\PerformanceSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\CommittedData;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

// DATA_MODEL 7: the export's keyset batch (`id > ?` in id order, limit 1000) must not scan the table.
beforeEach(function () {
    CommittedData::track();
    if (DB::table('persons')->count() === 0) {
        (new PerformanceSeeder)->withCount(6000)->run();
        DB::statement('ANALYZE TABLE persons, person_roles');
    }
});

afterAll(fn () => CommittedData::purge());

/** @return list<array{0: string, 1: array<int, mixed>}> the persons queries of one export batch */
function exportBatchStatements(PersonSearchFilters $filters): array
{
    $captured = [];
    DB::listen(function ($executed) use (&$captured) {
        if (str_contains($executed->sql, 'from `persons`')) {
            $captured[] = [$executed->sql, $executed->bindings];
        }
    });
    app(PersonSearchRepository::class)->exportBatch(new PersonSearchCriteria(SearchQuery::none(), $filters), 1000, 1000);

    return $captured;
}

it('reads an export batch by keyset without a full scan', function (string $filter) {
    $value = Person::query()->orderBy('id')->offset(500)->value($filter);
    $statements = exportBatchStatements(new PersonSearchFilters(...[(string) str($filter)->camel() => $value]));

    expect($statements)->toHaveCount(1);
    foreach ($statements as [$sql, $bindings]) {
        expect($sql)->not->toContain('offset')->and($sql)->toContain('`persons`.`id` >');
        $this->assertNoFullScan($sql, $bindings);
    }
})->with(['governorate_id', 'sector_id', 'region_id', 'org_task_id']);
