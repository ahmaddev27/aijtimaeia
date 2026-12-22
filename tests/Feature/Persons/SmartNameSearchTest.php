<?php

use App\Models\ExternalCase;
use App\Models\ExternalPerson;
use App\Models\Governorate;
use App\Models\MemberRequest;
use App\Models\Person;
use App\Models\User;
use App\Services\Lookups\LookupMapCache;
use App\Services\Search\NameSearchTerms;
use App\Support\ArabicNormalizer;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Spatie\Permission\Models\Permission;
use Tests\Support\CommittedData;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeViteManifest;

// InnoDB FULLTEXT only sees committed rows, so these tests cannot run inside a rolled-back transaction.
uses(DatabaseTruncation::class);

beforeEach(function () {
    CommittedData::track();
    FakeViteManifest::install();
    app(LookupMapCache::class)->forgetAll();
});

afterEach(fn () => FakeViteManifest::remove());
afterAll(fn () => CommittedData::purge());

/** The names the stored index holds: «ابو X» and «عبد الX» are joined into one word there. */
const SMART_NAMES = [
    'plain' => 'احمد سامر جبر',
    'abu' => 'احمد محمد ابو جبر',
    'abd' => 'سمير خالد عبد الرحيم',
    'short' => 'ليلى ابو عز',
];

/** @return list<string> */
function smartPersonNames(string $q): array
{
    Permission::findOrCreate('persons.view', 'web');
    $viewer = tap(User::factory()->create())->givePermissionTo('persons.view');
    $page = test()->actingAs($viewer)->get(route('persons.index', ['q' => $q]))->assertOk()->viewData('page');

    return collect($page['props']['results']['data'])->pluck('full_name')->sort()->values()->all();
}

/** @return list<int> */
function smartExternalIds(string $q, Governorate $governorate): array
{
    test()->actingAs(Ext::clerk($governorate));
    $page = test()->get(route('external-cases.index', ['q' => $q]))->assertOk()->viewData('page');

    return collect($page['props']['cases']['data'])->pluck('id')->sort()->values()->all();
}

/** @return list<string> */
function smartMemberRequestNames(string $q): array
{
    return NameSearchTerms::narrow(MemberRequest::query(), $q)->pluck('full_name')->sort()->values()->all();
}

function smartSeedPersons(): void
{
    foreach (SMART_NAMES as $name) {
        Person::factory()->create(['full_name' => $name, 'search_name' => ArabicNormalizer::forSearch($name)]);
    }
}

it('finds an «ابو» family name by its second part, and a plain one by the same word', function () {
    smartSeedPersons();

    expect(smartPersonNames('احمد جبر'))->toBe([SMART_NAMES['plain'], SMART_NAMES['abu']])
        ->and(smartPersonNames('جبر'))->toBe([SMART_NAMES['plain'], SMART_NAMES['abu']]);
});

it('keeps an explicit «ابو» exact and finds «عبد ال» names by the word after it', function () {
    smartSeedPersons();

    expect(smartPersonNames('احمد ابو جبر'))->toBe([SMART_NAMES['abu']])
        ->and(smartPersonNames('الرحيم'))->toBe([SMART_NAMES['abd']]);
});

it('finds a 2-letter part after «ابو» through the LIKE path', function () {
    smartSeedPersons();

    expect(smartPersonNames('ليلى عز'))->toBe([SMART_NAMES['short']])
        ->and(smartPersonNames('عز'))->toBe([SMART_NAMES['short']]);
});

it('does not let injected operators widen the match', function () {
    smartSeedPersons();

    expect(smartPersonNames('+احمد* -جبر ("ابو")'))->toBe([SMART_NAMES['abu']]);
});

it('gives the member-request search the same matching', function () {
    $governorate = Governorate::factory()->create();
    foreach ([SMART_NAMES['plain'], SMART_NAMES['abu']] as $name) {
        MemberRequest::factory()->added()->create(['governorate_id' => $governorate->id, 'full_name' => $name, 'search_name' => ArabicNormalizer::forSearch($name)]);
    }

    expect(smartMemberRequestNames('احمد جبر'))->toBe([SMART_NAMES['plain'], SMART_NAMES['abu']])
        ->and(smartMemberRequestNames('احمد ابو جبر'))->toBe([SMART_NAMES['abu']]);
});

it('gives the external-case list search the same matching', function () {
    $governorate = Governorate::factory()->create();
    $ids = [];
    foreach (['plain', 'abu'] as $key) {
        $name = SMART_NAMES[$key];
        $person = ExternalPerson::factory()->create(['governorate_id' => $governorate->id, 'full_name' => $name, 'search_name' => ArabicNormalizer::forSearch($name)]);
        $ids[$key] = ExternalCase::factory()->create(['external_person_id' => $person->id, 'governorate_id' => $governorate->id])->id;
    }

    expect(smartExternalIds('احمد جبر', $governorate))->toBe(collect($ids)->sort()->values()->all())
        ->and(smartExternalIds('احمد ابو جبر', $governorate))->toBe([$ids['abu']]);
});
