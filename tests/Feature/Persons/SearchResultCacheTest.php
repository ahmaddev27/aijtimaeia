<?php

use App\Enums\CaseStudyStatus;
use App\Enums\IdStatus;
use App\Enums\SearchType;
use App\Models\Person;
use App\Models\User;
use App\Services\Search\PersonSearchCriteria;
use App\Services\Search\PersonSearchFilters;
use App\Services\Search\PersonSearchIds;
use App\Services\Search\SearchQuery;
use App\Services\Search\SearchResultCache;
use App\Support\ArabicNormalizer;
use App\Support\DataVersion;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Spatie\Permission\Models\Permission;
use Tests\Support\CommittedData;

// InnoDB FULLTEXT only sees committed rows, so these tests cannot run inside a rolled-back transaction.
uses(DatabaseTruncation::class);

beforeEach(function () {
    CommittedData::track();
    Cache::flush();
});

afterAll(fn () => CommittedData::purge());

function cachedSearcher(): User
{
    Permission::findOrCreate('persons.view', 'web');

    return tap(User::factory()->create())->givePermissionTo('persons.view');
}

function cachedPerson(string $name, array $attributes = []): Person
{
    return Person::factory()->create([
        'full_name' => $name,
        'search_name' => ArabicNormalizer::forSearch($name),
    ] + $attributes);
}

/** @return list<string> */
function cachedSearchNames(string $query, ?User $user = null): array
{
    $page = test()->actingAs($user ?? cachedSearcher())->get(route('persons.index', ['q' => $query]))
        ->assertOk()->viewData('page');

    return array_column($page['props']['results']['data'], 'full_name');
}

function countQueries(Closure $work): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $work();
    $queries = array_filter(DB::getQueryLog(), fn (array $log): bool => str_contains($log['query'], 'count(*)') || stripos($log['query'], 'match(persons.search_name)') !== false);
    DB::disableQueryLog();

    return count($queries);
}

function nameCriteria(string $name): PersonSearchCriteria
{
    return new PersonSearchCriteria(new SearchQuery(SearchType::Name, ArabicNormalizer::forSearch($name)), new PersonSearchFilters);
}

it('does not run the match query when the same search repeats', function () {
    cachedPerson('خالد سالم');
    $user = cachedSearcher();

    $first = countQueries(fn () => cachedSearchNames('خالد', $user));
    $second = countQueries(fn () => cachedSearchNames('خالد', $user));

    expect($first)->toBe(1)->and($second)->toBe(0);
});

it('shows a change to a person on the very next search once the data version is bumped', function () {
    $person = cachedPerson('خالد سالم');
    $user = cachedSearcher();
    expect(cachedSearchNames('خالد', $user))->toBe(['خالد سالم']);

    $person->update(['full_name' => 'ماجد نصر', 'search_name' => ArabicNormalizer::forSearch('ماجد نصر')]);
    DataVersion::bump();

    expect(cachedSearchNames('خالد', $user))->toBe([])
        ->and(cachedSearchNames('ماجد', $user))->toBe(['ماجد نصر']);
});

it('always reads the rows fresh by primary key', function () {
    $person = cachedPerson('خالد سالم', ['phone_primary' => null]);
    $user = cachedSearcher();
    cachedSearchNames('خالد', $user);

    $person->update(['full_name' => 'خالد سالم الثاني']);

    expect(cachedSearchNames('خالد', $user))->toBe(['خالد سالم الثاني']);
});

it('drops an id whose row was deleted since it was cached', function () {
    $person = cachedPerson('خالد سالم');
    $user = cachedSearcher();
    cachedSearchNames('خالد', $user);

    DB::table('persons')->where('id', $person->id)->delete();

    expect(cachedSearchNames('خالد', $user))->toBe([]);
});

it('keeps the search text and the user out of the key', function () {
    $key = SearchResultCache::key(7, nameCriteria('خالد سالم'));

    expect($key)->toMatch('/^search:7:[0-9a-f]{32}$/')
        ->and($key)->toBe(SearchResultCache::key(7, nameCriteria('خالد سالم')))
        ->and($key)->not->toBe(SearchResultCache::key(7, nameCriteria('ماجد نصر')))
        ->and($key)->not->toBe(SearchResultCache::key(8, nameCriteria('خالد سالم')));
});

it('gives different keys to different filters, sort, direction, page and page size', function () {
    $base = nameCriteria('خالد');
    $keys = [
        SearchResultCache::key(1, $base),
        SearchResultCache::key(1, new PersonSearchCriteria($base->query, new PersonSearchFilters(idStatus: IdStatus::Valid))),
        SearchResultCache::key(1, new PersonSearchCriteria($base->query, $base->filters, 'id')),
        SearchResultCache::key(1, new PersonSearchCriteria($base->query, $base->filters, 'full_name', 'desc')),
        SearchResultCache::key(1, new PersonSearchCriteria($base->query, $base->filters, 'full_name', 'asc', 2)),
        SearchResultCache::key(1, new PersonSearchCriteria($base->query, $base->filters, 'full_name', 'asc', 1, 50)),
    ];

    expect(array_unique($keys))->toHaveCount(count($keys));
});

it('stores integers only in Redis, with no name, id or phone', function () {
    Config::set('database.redis.client', 'predis');
    Config::set('database.redis.options.prefix', 'search_cache_test_');
    Config::set('database.redis.cache.database', 13);
    Config::set('cache.default', 'redis');
    app()->forgetInstance('cache.store');
    app()->forgetInstance(SearchResultCache::class);
    Cache::purge('redis');

    try {
        Redis::connection('cache')->flushdb();
    } catch (Throwable) {
        $this->markTestSkipped('Redis is not available.');
    }

    $person = cachedPerson('خالد سالم', ['phone_primary' => '0591234567']); // @fake-pii
    cachedSearchNames('خالد');

    $keys = Redis::connection('cache')->keys('*search:*');
    expect($keys)->toHaveCount(1);
    $raw = Redis::connection('cache')->get(substr($keys[0], strlen('search_cache_test_')));
    $value = unserialize($raw);

    expect(json_decode($value, true))->toBe(['ids' => [$person->id], 'total' => 1])
        ->and($raw)->not->toContain('خالد')->not->toContain('0591234567')->not->toContain((string) $person->national_id) // @fake-pii
        ->and($keys[0])->not->toContain('خالد');

    Redis::connection('cache')->flushdb();
});

it('expires the entry after 300 seconds', function () {
    $cache = Mockery::mock(Repository::class);
    $cache->shouldReceive('get')->once()->andReturnNull();
    $cache->shouldReceive('put')->once()->with(Mockery::pattern('/^search:\d+:[0-9a-f]{32}$/'), '{"ids":[3,1],"total":9}', 300);

    $result = (new SearchResultCache($cache))->remember(nameCriteria('خالد'), fn () => new PersonSearchIds([3, 1], 9));

    expect($result->ids)->toBe([3, 1])->and($result->total)->toBe(9);
});

it('runs the query when the cache store throws', function () {
    $cache = Mockery::mock(Repository::class);
    $cache->shouldReceive('get')->andThrow(new RuntimeException('Connection refused'));
    $cache->shouldReceive('put')->andThrow(new RuntimeException('Connection refused'));

    $result = (new SearchResultCache($cache))->remember(nameCriteria('خالد'), fn () => new PersonSearchIds([5], 1));

    expect($result->ids)->toBe([5]);
});

it('still searches when the cache is down for the whole request', function () {
    cachedPerson('خالد سالم');
    $broken = Mockery::mock(Repository::class);
    $broken->shouldReceive('get')->andThrow(new RuntimeException('down'));
    $broken->shouldReceive('put')->andThrow(new RuntimeException('down'));
    app()->instance(SearchResultCache::class, new SearchResultCache($broken));

    expect(cachedSearchNames('خالد'))->toBe(['خالد سالم']);
});

it('ignores a corrupt cached value and queries again', function () {
    $cache = Mockery::mock(Repository::class);
    $cache->shouldReceive('get')->andReturn('{"ids":["a"],"total":"x"}');
    $cache->shouldReceive('put')->once();

    $result = (new SearchResultCache($cache))->remember(nameCriteria('خالد'), fn () => new PersonSearchIds([2], 1));

    expect($result->ids)->toBe([2]);
});

it('does not bump the data version when the transaction rolls back', function () {
    $before = DataVersion::current();

    try {
        DB::transaction(function () {
            DataVersion::bumpAfterCommit();
            throw new RuntimeException('cancelled');
        });
    } catch (RuntimeException) {
    }

    expect(DataVersion::current())->toBe($before);

    DB::transaction(fn () => DataVersion::bumpAfterCommit());

    expect(DataVersion::current())->toBe($before + 1);
});

it('gives two case-study statuses two cache keys', function () {
    $query = nameCriteria('خالد')->query;
    $pending = SearchResultCache::key(1, new PersonSearchCriteria($query, new PersonSearchFilters(caseStudyStatus: CaseStudyStatus::Pending)));
    $disbursed = SearchResultCache::key(1, new PersonSearchCriteria($query, new PersonSearchFilters(caseStudyStatus: CaseStudyStatus::Disbursed)));

    expect($pending)->not->toBe($disbursed)->and($pending)->not->toBe(SearchResultCache::key(1, nameCriteria('خالد')));
});
