<?php

use App\Enums\Gender;
use App\Enums\IdStatus;
use App\Models\Committee;
use App\Models\Governorate;
use App\Models\Person;
use App\Models\PersonRole;
use App\Models\User;
use App\Services\Lookups\LookupMapCache;
use App\Support\ArabicNormalizer;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\Support\CommittedData;
use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;

// InnoDB FULLTEXT only sees committed rows, so these tests cannot run inside a rolled-back transaction.
uses(DatabaseTruncation::class);

beforeEach(fn () => CommittedData::track());

// Truncation only runs before each test: leave the tables empty for the transaction-based suites that follow.
afterAll(fn () => CommittedData::purge());

function searcher(): User
{
    Permission::findOrCreate('persons.view', 'web');

    return tap(User::factory()->create())->givePermissionTo('persons.view');
}

function makePerson(string $name, array $attributes = []): Person
{
    return Person::factory()->create([
        'full_name' => $name,
        'search_name' => ArabicNormalizer::forSearch($name),
    ] + $attributes);
}

function searchResults(array $params): array
{
    $page = test()->actingAs(searcher())->get(route('persons.index', $params))->assertOk()->viewData('page');

    return $page['props']['results'];
}

function searchTotal(array $params): int
{
    return searchResults($params)['total'];
}

function searchNames(array $params): array
{
    return array_column(searchResults($params)['data'], 'full_name');
}

it('requires the persons.view permission', function () {
    $this->actingAs(User::factory()->create())->get(route('persons.index'))->assertForbidden();
});

it('redirects guests to the login page', function () {
    $this->get(route('persons.index'))->assertRedirect(route('login'));
});

it('renders an empty page when nothing is searched', function () {
    makePerson('خالد سالم');

    $this->actingAs(searcher())->get(route('persons.index'))
        ->assertInertia(fn (Assert $page) => $page->component('persons/index')->where('results.total', 0));
});

it('returns only the matching person for nine digits', function () {
    $id = FakeNationalId::withChecksum();
    makePerson('خالد سالم', ['national_id' => $id]);
    makePerson('ماجد نصر');

    expect(searchNames(['q' => $id]))->toBe(['خالد سالم']);
});

it('never answers a nine-digit search by phone and shows the hint', function () {
    makePerson('خالد سالم', ['phone_primary' => '0591234567']); // @fake-pii

    $this->actingAs(searcher())->get(route('persons.index', ['q' => '059123456']))
        ->assertInertia(fn (Assert $page) => $page->where('results.total', 0)->where('results.hint', __('persons.hints.phone_full')));
});

it('matches a full phone against both numbers and a prefix', function () {
    $primary = FakePhone::local();
    $secondary = FakePhone::local();
    makePerson('خالد سالم', ['phone_primary' => $primary, 'phone_secondary' => null]);
    makePerson('ماجد نصر', ['phone_primary' => null, 'phone_secondary' => $secondary]);

    expect(searchNames(['q' => $primary]))->toBe(['خالد سالم'])
        ->and(searchNames(['q' => $secondary]))->toBe(['ماجد نصر'])
        ->and(searchNames(['q' => substr($secondary, 0, 5)]))->toContain('ماجد نصر');
});

it('finds names in any word order and ignores hamza differences', function () {
    makePerson('أحمد محمد علي');
    makePerson('سامر يوسف');

    expect(searchNames(['q' => 'علي احمد']))->toBe(['أحمد محمد علي'])
        ->and(searchNames(['q' => 'إحمد محمد']))->toBe(['أحمد محمد علي']);
});

it('finds a short word such as عز without any filter', function () {
    makePerson('محمد عز الدين');
    makePerson('سامر يوسف');

    expect(searchNames(['q' => 'عز']))->toBe(['محمد عز الدين'])
        ->and(searchNames(['q' => 'محمد عز']))->toBe(['محمد عز الدين']);
});

it('matches short words at word starts only', function () {
    makePerson('سامر بعز');

    expect(searchNames(['q' => 'عز']))->toBe([]);
});

it('rejects invalid input with a 422', function (array $params, string $field) {
    $this->actingAs(searcher())->getJson(route('persons.index', $params))
        ->assertStatus(422)->assertJsonValidationErrors($field);
})->with([
    'per page 500' => [['q' => 'محمد', 'per_page' => 500], 'per_page'],
    'unknown sort' => [['q' => 'محمد', 'sort' => 'phone_primary'], 'sort'],
    'sql in sort' => [['q' => 'محمد', 'sort' => 'id; DROP TABLE persons'], 'sort'],
    'bad direction' => [['q' => 'محمد', 'dir' => 'sideways'], 'dir'],
]);

/** The page answered the refused query itself: 200, no results, the reason in its own prop, nothing flashed. */
function expectRefused($response, string $message): void
{
    $response->assertOk()->assertSessionHasNoErrors();
    $props = $response->viewData('page')['props'];

    expect($props['searchError'])->toBe($message)
        ->and($props['results']['data'])->toBe([])
        ->and($props['results']['total'])->toBe(0);
}

it('answers a text that cannot be searched yet with a message and no results, not a redirect', function (array $params, string $message) {
    makePerson('خالد سالم');

    expectRefused($this->actingAs(searcher())->get(route('persons.index', $params)), $message);
})->with([
    'two digits' => [['q' => '12'], 'أدخل 9 أرقام للهوية أو رقم جوال.'],
    'eight digits not 05' => [['q' => '12345678'], 'أدخل 9 أرقام للهوية أو رقم جوال.'],
    'ten digits not 05' => [['q' => '1234567890'], 'أدخل 9 أرقام للهوية أو رقم جوال.'],
    'eleven digits' => [['q' => '12345678901'], 'أدخل 9 أرقام للهوية أو رقم جوال.'],
    'one letter' => [['q' => 'ع'], 'أدخل حرفين على الأقل للبحث بالاسم.'],
    'one letter with filter' => [['q' => 'ع', 'governorate_id' => 1], 'أدخل حرفين على الأقل للبحث بالاسم.'],
    'verified alone' => [['is_verified' => 1], 'لا يمكن الفلترة بالتحقق أو الجنس أو المصدر وحدها، أضف فلتراً آخر أو نص بحث.'],
    'gender alone' => [['gender' => 'male'], 'لا يمكن الفلترة بالتحقق أو الجنس أو المصدر وحدها، أضف فلتراً آخر أو نص بحث.'],
    'source alone' => [['source' => 'manual'], 'لا يمكن الفلترة بالتحقق أو الجنس أو المصدر وحدها، أضف فلتراً آخر أو نص بحث.'],
    'valid id status alone' => [['id_status' => 'valid'], 'لا يمكن الفلترة بالتحقق أو الجنس أو المصدر وحدها، أضف فلتراً آخر أو نص بحث.'],
]);

it('keeps the typed text in the answer to a refused query', function () {
    $page = $this->actingAs(searcher())->get(route('persons.index', ['q' => '1234']))->viewData('page');

    expect($page['props']['query'])->toBe('1234');
});

it('shows the person for the full number right after a refused partial one, with no leftover error', function () {
    $nationalId = FakeNationalId::withChecksum();
    makePerson('خالد سالم', ['national_id' => $nationalId]);
    $user = searcher();

    expectRefused($this->actingAs($user)->get(route('persons.index', ['q' => substr($nationalId, 0, 5)])), 'أدخل 9 أرقام للهوية أو رقم جوال.');
    $page = $this->actingAs($user)->get(route('persons.index', ['q' => $nationalId]))->assertOk()->assertSessionHasNoErrors()->viewData('page');

    expect($page['props']['searchError'])->toBeNull()
        ->and(array_column($page['props']['results']['data'], 'full_name'))->toBe(['خالد سالم']);
});

it('never reaches the database or the search cache for a refused query', function () {
    makePerson('خالد سالم');
    $user = searcher();
    $this->actingAs($user)->get(route('persons.index'))->assertOk();
    DB::flushQueryLog();
    DB::enableQueryLog();

    $this->actingAs($user)->get(route('persons.index', ['q' => '12']))->assertOk();

    $touched = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, '`persons`'));
    expect($touched)->toBeEmpty();
});

it('still refuses a persons export of a text that cannot be searched yet', function (array $params, string $field) {
    Permission::findOrCreate('persons.export', 'web');
    $user = tap(User::factory()->create())->givePermissionTo('persons.export');

    $this->actingAs($user)->getJson(route('persons.export', $params))
        ->assertStatus(422)->assertJsonValidationErrors($field);
})->with([
    'partial number' => [['q' => '12'], 'q'],
    'one letter' => [['q' => 'ع'], 'q'],
    'secondary filter alone' => [['gender' => 'male'], 'filters'],
]);

it('accepts a secondary filter together with a search or an indexed filter', function () {
    $governorate = Governorate::factory()->create();
    makePerson('خالد سالم', ['gender' => Gender::Male, 'governorate_id' => $governorate->id]);
    makePerson('خالد منير', ['gender' => Gender::Female, 'governorate_id' => $governorate->id]);

    expect(searchNames(['q' => 'خالد', 'gender' => 'male']))->toBe(['خالد سالم'])
        ->and(searchNames(['governorate_id' => $governorate->id, 'gender' => 'female']))->toBe(['خالد منير']);
});

it('applies the list, id status and committee filters', function () {
    $committee = Committee::factory()->create();
    $member = makePerson('خالد سالم', ['is_leadership' => true, 'in_allowance_list' => true, 'id_status' => IdStatus::Missing]);
    PersonRole::factory()->create(['person_id' => $member->id, 'committee_id' => $committee->id]);
    makePerson('ماجد نصر');

    expect(searchTotal(['committee_id' => $committee->id]))->toBe(1)
        ->and(searchTotal(['is_leadership' => 1]))->toBe(1)
        ->and(searchTotal(['in_allowance_list' => 1]))->toBe(1)
        ->and(searchTotal(['id_status' => 'missing']))->toBe(1)
        ->and(searchTotal(['committee_id' => $committee->id + 100]))->toBe(0);
});

it('accepts true and false as boolean filter values like 1 and 0', function (string $key) {
    makePerson('خالد سالم', [$key => true]);
    makePerson('ماجد نصر', [$key => false]);

    expect(searchNames([$key => 'true']))->toBe(['خالد سالم'])
        ->and(searchNames([$key => 'TRUE']))->toBe(searchNames([$key => 1]))
        ->and(searchTotal([$key => 'false']))->toBe(searchTotal([$key => 0]));
})->with(['is_leadership', 'in_allowance_list']);

it('still rejects junk boolean filter values', function () {
    $this->actingAs(searcher())->get(route('persons.index', ['in_allowance_list' => 'yes2']))
        ->assertSessionHasErrors('in_allowance_list');
});

it('sorts by the allow-listed columns in both directions', function () {
    foreach (['باسم خالد', 'سامر خالد', 'علي خالد'] as $name) {
        makePerson($name);
    }

    expect(searchNames(['q' => 'خالد', 'sort' => 'full_name', 'dir' => 'asc']))->toBe(['باسم خالد', 'سامر خالد', 'علي خالد'])
        ->and(searchNames(['q' => 'خالد', 'sort' => 'full_name', 'dir' => 'desc']))->toBe(['علي خالد', 'سامر خالد', 'باسم خالد'])
        ->and(searchNames(['q' => 'خالد', 'sort' => 'id', 'dir' => 'asc']))->toBe(['باسم خالد', 'سامر خالد', 'علي خالد']);
});

it('pages deep results without repeating rows', function () {
    Person::factory()->count(30)->create(['full_name' => 'خالد سالم', 'search_name' => 'خالد سالم']);

    $first = searchResults(['q' => 'خالد', 'per_page' => 25, 'page' => 1]);
    $second = searchResults(['q' => 'خالد', 'per_page' => 25, 'page' => 2]);
    $beyond = searchResults(['q' => 'خالد', 'per_page' => 25, 'page' => 3]);

    expect($first['data'])->toHaveCount(25)
        ->and($second['data'])->toHaveCount(5)
        ->and($second['last_page'])->toBe(2)
        ->and($beyond['data'])->toBe([])
        ->and(array_column($first['data'], 'id'))->not->toContain(...array_column($second['data'], 'id'));
});

it('runs exactly three persons queries for a page of 100 on a cold cache and one when it repeats', function () {
    Person::factory()->count(120)->create(['full_name' => 'خالد سالم', 'search_name' => 'خالد سالم']);
    $user = searcher();
    $lookups = app(LookupMapCache::class);
    $lookups->governorates();
    $lookups->sectors();
    $lookups->regions();
    $lookups->orgTasks();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($user)->get(route('persons.index', ['q' => 'خالد', 'per_page' => 100]))
        ->assertInertia(fn (Assert $page) => $page->where('results.total', 120)->has('results.data', 100));

    $personQueries = fn () => array_filter(DB::getQueryLog(), fn (array $entry): bool => str_contains($entry['query'], '`persons`'));
    expect($personQueries())->toHaveCount(3);

    DB::flushQueryLog();
    $this->actingAs($user)->get(route('persons.index', ['q' => 'خالد', 'per_page' => 100]))->assertOk();
    expect($personQueries())->toHaveCount(1);
});

it('does not fail or widen the result for SQL injection attempts', function (string $input) {
    makePerson('خالد سالم');

    $this->actingAs(searcher())->get(route('persons.index', ['q' => $input]))->assertStatus(200);
    expect(searchTotal(['q' => $input]))->toBe(0)->and(Person::query()->count())->toBe(1);
})->with([
    "' OR '1'='1",
    "خالد' OR 1=1 --",
    '"; DROP TABLE persons; --',
    "عز') UNION SELECT 1 --",
]);

it('refuses a lone wildcard or backslash with an Arabic message instead of scanning', function (string $input) {
    makePerson('خالد سالم');

    expect($this->actingAs(searcher())->get(route('persons.index', ['q' => $input]))->assertOk()->assertSessionHasNoErrors()
        ->viewData('page')['props']['searchError'])->not->toBeNull();
})->with(['%', '_ _', '\\']);

it('strips boolean mode operators from the name', function () {
    makePerson('خالد سالم');

    expect(searchNames(['q' => '+خالد* -سالم']))->toBe(['خالد سالم'])
        ->and(searchNames(['q' => '"خالد"']))->toBe(['خالد سالم'])
        ->and(searchNames(['q' => '(خالد) ~سالم @']))->toBe(['خالد سالم']);
});

it('reads lookup names from the cache without joins', function () {
    $governorate = Governorate::factory()->create(['name' => 'محافظة اختبار']);
    makePerson('خالد سالم', ['governorate_id' => $governorate->id]);

    expect(searchResults(['q' => 'خالد'])['data'][0]['governorate'])->toBe('محافظة اختبار');
});

it('answers 429 after 120 searches a minute', function () {
    $user = searcher();
    RateLimiter::clear('search');

    for ($i = 0; $i < 120; $i++) {
        $this->actingAs($user)->get(route('persons.index'))->assertOk();
    }

    $this->actingAs($user)->get(route('persons.index'))->assertStatus(429);
});

it('forgets every lookup key', function () {
    Governorate::factory()->create();
    $lookups = app(LookupMapCache::class);
    $lookups->governorates();

    $lookups->forgetAll();

    expect(Cache::has('lookup:governorates'))->toBeFalse();
});

it('finds a long name by any subset of its parts in any order, and folds hamza letters', function (string $query) {
    makePerson('أحمد سهيل عبد الرحيم جبر');
    makePerson('سامر يوسف');

    expect(searchNames(['q' => $query]))->toBe(['أحمد سهيل عبد الرحيم جبر']);
})->with(['احمد جبر', 'جبر احمد', 'احمد عبد الرحيم']);

it('finds a name stored with hamza under alef by a query with a plain alef', function (string $stored, string $query) {
    makePerson($stored);

    expect(searchNames(['q' => $query]))->toBe([$stored]);
})->with([
    'إ' => ['إسماعيل خالد', 'اسماعيل خالد'],
    'آ' => ['آمنة سالم', 'امنة سالم'],
]);

it('keeps at most the cap of a very common name word, orders them, and asks to narrow', function () {
    config(['search.name_match_cap' => 3]);
    foreach (['علي اسم', 'علي بسم', 'علي جسم', 'علي دسم', 'علي هسم'] as $name) {
        makePerson($name);
    }

    $results = searchResults(['q' => 'علي']);

    expect($results['total'])->toBe(3)->and($results['data'])->toHaveCount(3)
        ->and($results['hint'])->toContain('أضف كلمة');
});

it('shows every match and no hint while the matches fit the cap', function () {
    config(['search.name_match_cap' => 3]);
    foreach (['سامر أول', 'سامر ثان'] as $name) {
        makePerson($name);
    }

    $results = searchResults(['q' => 'سامر']);

    expect($results['total'])->toBe(2)->and($results['hint'])->toBeNull();
});
