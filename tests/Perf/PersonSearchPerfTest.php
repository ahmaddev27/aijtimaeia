<?php

use App\Models\Person;
use App\Services\PersonSearchService;
use App\Services\Search\PersonSearchCriteria;
use App\Services\Search\PersonSearchFilters;
use App\Services\Search\SearchQueryClassifier;
use Database\Seeders\PerformanceSeeder;
use Illuminate\Support\Facades\DB;

// NFR-PERF-01/02. Not in a default suite: run it by hand on an empty test database.
//   DB_DATABASE=aijtimaeia_testing_25 php artisan migrate:fresh && DB_DATABASE=aijtimaeia_testing_25 php artisan test tests/Perf
// The 100K rows are committed (FULLTEXT only sees committed rows); purge them afterwards with migrate:fresh.
const ID_BUDGET_MS = 50;
const NAME_P95_BUDGET_MS = 300;
const SAMPLES = 30;

beforeEach(function () {
    if (DB::table('persons')->count() === 0) {
        (new PerformanceSeeder)->run();
        DB::statement('ANALYZE TABLE persons');
    }
});

function searchMs(string $query, ?PersonSearchFilters $filters = null, int $page = 1): float
{
    $criteria = new PersonSearchCriteria(
        app(SearchQueryClassifier::class)->classify($query),
        $filters ?? new PersonSearchFilters,
        PersonSearchCriteria::DEFAULT_SORT,
        'asc',
        $page,
        50,
    );
    $started = hrtime(true);
    app(PersonSearchService::class)->search($criteria);

    return (hrtime(true) - $started) / 1e6;
}

function percentile95(array $samples): float
{
    sort($samples);

    return $samples[(int) ceil(0.95 * count($samples)) - 1];
}

it('finds a person by national id in under 50 ms', function () {
    $ids = Person::query()->whereNotNull('national_id')->inRandomOrder()->limit(SAMPLES)->pluck('national_id');
    searchMs($ids->first());

    $times = $ids->map(fn (string $id): float => searchMs($id))->all();
    fwrite(STDERR, sprintf("\n[perf] id search p95 = %.1f ms, max = %.1f ms\n", percentile95($times), max($times)));

    expect(percentile95($times))->toBeLessThan(ID_BUDGET_MS);
})->group('perf');

it('searches names with filters at a p95 under 300 ms', function () {
    $words = Person::query()->inRandomOrder()->limit(SAMPLES)->pluck('search_name')
        ->map(fn (string $name): string => explode(' ', $name)[0].' '.last(explode(' ', $name)))->all();
    $filters = new PersonSearchFilters(governorateId: Person::query()->value('governorate_id'));
    searchMs($words[0], $filters);

    $times = array_map(fn (string $query): float => searchMs($query, $filters), $words);
    $deep = searchMs($words[0], $filters, 40);
    fwrite(STDERR, sprintf("\n[perf] name+filter p95 = %.1f ms, max = %.1f ms, deep page = %.1f ms\n", percentile95($times), max($times), $deep));

    expect(percentile95($times))->toBeLessThan(NAME_P95_BUDGET_MS);
})->group('perf');

it('answers a repeated common-word search from the cache', function () {
    $common = DB::table('persons')->selectRaw("SUBSTRING_INDEX(search_name, ' ', 1) as word, COUNT(*) as hits")
        ->groupBy('word')->orderByDesc('hits')->limit(3)->pluck('word')->all();
    $queries = [$common[0].' '.$common[1], $common[1].' '.$common[2], $common[0]];

    foreach ($queries as $i => $query) {
        Cache::flush();
        $first = searchMs($query);
        $cached = array_map(fn (): float => searchMs($query), range(1, 10));
        sort($cached);
        fwrite(STDERR, sprintf("\n[perf] common words (%d) first run = %.1f ms, cached repeat median = %.1f ms\n", $i, $first, $cached[5]));

        expect($cached[5])->toBeLessThan($first);
    }
})->group('perf');
