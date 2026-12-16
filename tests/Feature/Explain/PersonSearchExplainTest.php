<?php

use App\Enums\IdStatus;
use App\Models\Person;
use App\Services\PersonSearchService;
use App\Services\Search\PersonSearchCriteria;
use App\Services\Search\PersonSearchFilters;
use App\Services\Search\SearchQueryClassifier;
use Database\Seeders\PerformanceSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\CommittedData;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

// DATA_MODEL 7 and 11.2: every query the person search runs must use an index. The optimizer only
// picks one on a realistic table, so a seeded volume is committed (FULLTEXT only sees committed rows)
// and purged in afterAll so the transaction-based suites that follow start empty.
const EXPLAIN_PERSONS = 6000;

beforeEach(function () {
    CommittedData::track();
    if (DB::table('persons')->count() === 0) {
        (new PerformanceSeeder)->withCount(EXPLAIN_PERSONS)->run();
        DB::statement('ANALYZE TABLE persons, person_roles');
    }
});

afterAll(fn () => CommittedData::purge());

/**
 * Runs a search and returns every persons query it sent, as [sql, bindings].
 *
 * @return list<array{0: string, 1: array<int, mixed>}>
 */
function searchStatements(string $query, ?PersonSearchFilters $filters = null, string $sort = 'full_name', int $page = 1): array
{
    $criteria = new PersonSearchCriteria(
        app(SearchQueryClassifier::class)->classify($query),
        $filters ?? new PersonSearchFilters,
        $sort,
        'asc',
        $page,
        50,
    );
    $captured = [];
    DB::listen(function ($executed) use (&$captured) {
        if (str_contains($executed->sql, 'from `persons`')) {
            $captured[] = [$executed->sql, $executed->bindings];
        }
    });
    app(PersonSearchService::class)->search($criteria);

    return $captured;
}

/**
 * A plan row read as a full scan: a base table with type ALL (derived tables are named <derivedN>).
 *
 * @param  array<int, mixed>  $bindings
 * @return list<object>
 */
function fullScans(string $sql, array $bindings): array
{
    return array_values(array_filter(
        DB::select('EXPLAIN '.$sql, $bindings),
        fn (object $row): bool => $row->type === 'ALL' && ! str_starts_with((string) $row->table, '<'),
    ));
}

/** @param  list<array{0: string, 1: array<int, mixed>}>  $statements */
function expectNoFullScan(array $statements): void
{
    expect($statements)->not->toBeEmpty();

    foreach ($statements as [$sql, $bindings]) {
        expect(fullScans($sql, $bindings))->toBeEmpty("Full scan in: {$sql}");
    }
}

/** @param  list<array{0: string, 1: array<int, mixed>}>  $statements */
function plans(array $statements): string
{
    return json_encode(array_map(fn (array $s): array => array_map(
        fn (object $row): array => [$row->table, $row->type, $row->key],
        DB::select('EXPLAIN '.$s[0], $s[1]),
    ), $statements));
}

function sample(string $column): mixed
{
    return Person::query()->whereNotNull($column)->orderBy('id')->offset(700)->value($column);
}

it('looks a person up by national id through the unique index', function () {
    $statements = searchStatements(sample('national_id'));

    expectNoFullScan($statements);
    expect(plans($statements))->toContain('uq_persons_national_id');
});

it('looks a full phone up through both phone indexes', function () {
    $statements = searchStatements(sample('phone_primary'));

    expectNoFullScan($statements);
    expect(plans($statements))->toContain('idx_persons_phone_primary')->toContain('idx_persons_phone_secondary');
});

it('looks a phone prefix up with a range on both phone indexes', function () {
    $statements = searchStatements(substr(sample('phone_primary'), 0, 6));

    expectNoFullScan($statements);
    expect(plans($statements))->toContain('idx_persons_phone_primary')->toContain('idx_persons_phone_secondary');
});

it('searches a name through the fulltext index', function () {
    $words = explode(' ', sample('search_name'));
    $statements = searchStatements($words[0].' '.last($words));

    expectNoFullScan($statements);
    expect(plans($statements))->toContain('ft_persons_names');
});

it('keeps the fulltext index when a short word is added', function () {
    $statements = searchStatements(explode(' ', sample('search_name'))[0].' عز');

    expectNoFullScan($statements);
    expect(plans($statements))->toContain('ft_persons_names');
});

// The single documented exception (DATA_MODEL 7.3): every word shorter than 3 letters means LIKE only.
it('allows a full scan only when every word is short', function () {
    $statements = searchStatements('عز');

    $scans = array_merge(...array_map(fn (array $s): array => fullScans($s[0], $s[1]), $statements));
    expect($scans)->not->toBeEmpty();
});

it('serves each indexed filter without a full scan', function (string $filter) {
    $value = Person::query()->orderBy('id')->offset(500)->value($filter);
    $filters = new PersonSearchFilters(...[(string) str($filter)->camel() => $value]);

    expectNoFullScan(searchStatements('', $filters));
})->with(['governorate_id', 'sector_id', 'region_id', 'org_task_id']);

it('serves the leadership and allowance flags with their indexes', function () {
    expectNoFullScan(searchStatements('', new PersonSearchFilters(isLeadership: true)));
    expectNoFullScan(searchStatements('', new PersonSearchFilters(inAllowanceList: true)));
});

it('serves the committee filter through person_roles', function () {
    $committee = DB::table('person_roles')->whereNotNull('committee_id')->value('committee_id');
    $statements = searchStatements('', new PersonSearchFilters(committeeId: $committee));

    expectNoFullScan($statements);
    expect(plans($statements))->toContain('person_roles');
});

it('serves a review id status through its index (valid is a secondary filter)', function () {
    expectNoFullScan(searchStatements('', new PersonSearchFilters(idStatus: IdStatus::Missing)));
});

it('adds secondary filters on top of an indexed search without a full scan', function () {
    $person = Person::query()->orderBy('id')->offset(900)->first();
    $filters = new PersonSearchFilters(governorateId: $person->governorate_id, isVerified: $person->is_verified, gender: $person->gender, source: $person->source);

    expectNoFullScan(searchStatements(sample('national_id'), $filters));
});

it('pages ids from the index and then reads the rows by primary key', function (string $sort) {
    $governorateId = (int) DB::table('persons')->value('governorate_id');
    $statements = searchStatements('', new PersonSearchFilters(governorateId: $governorateId), $sort, 20);

    expectNoFullScan($statements);
    $rowsQuery = collect($statements)->first(fn (array $s): bool => str_contains($s[0], '`persons`.`id` in ('));
    expect($rowsQuery)->not->toBeNull();
    $rows = collect(DB::select('EXPLAIN '.$rowsQuery[0], $rowsQuery[1]))->where('table', 'persons')->first();
    expect($rows->type)->toBe('range')->and($rows->key)->toBe('PRIMARY');
})->with(['full_name', 'national_id', 'id']);

// #48: a far page of one governorate sorted by name must read the rows already sorted, not sort the whole governorate.
it('serves a far governorate page sorted by name from the governorate-name index', function () {
    $governorate = Person::query()->selectRaw('governorate_id, count(*) as total')->groupBy('governorate_id')
        ->orderByDesc('total')->value('governorate_id');
    $statements = searchStatements('', new PersonSearchFilters(governorateId: (int) $governorate), 'full_name', 20);

    expectNoFullScan($statements);
    expect(plans($statements))->toContain('idx_persons_gov_name');
});

// #327: one very common word must not sort and count every match; the match set is cut at the cap, still on the fulltext index.
it('bounds a single-word name search with a limit on the fulltext index and a primary-key page', function () {
    config(['search.name_match_cap' => 100]);
    $statements = searchStatements(explode(' ', sample('search_name'))[0]);

    expectNoFullScan($statements);
    expect($statements)->toHaveCount(3)->and(plans($statements))->toContain('ft_persons_names');

    [$probe, $page] = $statements; // the third reads the page's rows by primary key
    expect(strtolower($probe[0]))->toContain('limit 101');
    expect(json_encode(DB::select('EXPLAIN '.$probe[0], $probe[1])))->not->toContain('filesort');
    $rows = collect(DB::select('EXPLAIN '.$page[0], $page[1]))->where('table', 'persons')->first();
    expect($rows->key)->toBe('PRIMARY');
});

// #385: the name search is still ONE match over the approved name and the other spellings, on the one fulltext index.
it('matches the approved name and the other spellings in one fulltext match', function () {
    $statements = searchStatements(explode(' ', sample('search_name'))[0]);

    expectNoFullScan($statements);
    expect(strtolower(json_encode(array_column($statements, 0))))->toContain('other_search_names')
        ->and(collect($statements)->filter(fn (array $s): bool => str_contains(strtolower($s[0]), 'match('))->count())->toBe(1);
});

// #385: the start of an id is a range on the unique key, cut at the cap like a very common name word.
it('reads the start of a national id as a range on the unique key, bounded by the cap', function (int $digits) {
    config(['search.name_match_cap' => 100]);
    $statements = searchStatements(substr(sample('national_id'), 0, $digits));

    expectNoFullScan($statements);
    [$probe] = $statements;
    $plan = collect(DB::select('EXPLAIN '.$probe[0], $probe[1]))->where('table', 'persons')->first();
    expect($plan->key)->toBe('uq_persons_national_id')->and($plan->type)->toBe('range')
        ->and(strtolower($probe[0]))->toContain('limit 101');
})->with([3, 5, 8]);
