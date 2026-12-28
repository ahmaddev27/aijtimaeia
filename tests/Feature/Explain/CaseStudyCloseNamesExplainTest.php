<?php

use App\Repositories\Contracts\PersonSearchRepository;
use App\Services\Search\CloseNameQuery;
use Database\Seeders\PerformanceSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\CommittedData;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

// The optimizer only picks the FULLTEXT index on a realistic, committed table.
beforeEach(function () {
    CommittedData::track();
    if (DB::table('persons')->count() === 0) {
        (new PerformanceSeeder)->withCount(3000)->run();
        DB::statement('ANALYZE TABLE persons');
    }
});

afterAll(fn () => CommittedData::purge());

it('gathers every tier of close name candidates through the names FULLTEXT index', function () {
    $name = (string) DB::table('persons')->value('search_name');
    $tiers = app(CloseNameQuery::class)->tiers($name);
    expect($tiers)->not->toBeEmpty();

    foreach ($tiers as $expression) {
        $sent = $this->sentQueries(fn () => app(PersonSearchRepository::class)->closeNameCandidates($expression, $name, 200));

        expect($sent)->toHaveCount(1);
        $this->assertAccessPath($sent[0]['query'], 'persons', 'ft_persons_names', ['fulltext'], $sent[0]['bindings']);
    }
});
