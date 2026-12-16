<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Models\CaseStudy;
use App\Models\Person;
use App\Models\SourceRecord;
use App\Models\User;
use App\Services\Persons\PersonOtherNamesService;
use App\Support\ArabicNormalizer;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\Support\CommittedData;
use Tests\Support\FakeNationalId;
use Tests\Support\FakeViteManifest;

// InnoDB FULLTEXT only sees committed rows, so these tests cannot run inside a rolled-back transaction.
uses(DatabaseTruncation::class);

beforeEach(function () {
    CommittedData::track();
    FakeViteManifest::install();
});
afterEach(fn () => FakeViteManifest::remove());
afterAll(fn () => CommittedData::purge());

function otherViewer(string ...$permissions): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
        $user->givePermissionTo($permission);
    }

    return $user;
}

/** A person whose approved name is $approved and whose imported rows spell it as each of $spellings. */
function otherPerson(string $approved, array $spellings = []): Person
{
    $person = Person::factory()->create(['full_name' => $approved]);

    foreach ($spellings as $spelling) {
        SourceRecord::factory()->create(['person_id' => $person->id, 'raw_data' => ['م' => '1', 'الاسم رباعي' => $spelling]]);
    }

    app(PersonOtherNamesService::class)->refresh([$person->id]);

    return $person->fresh();
}

/** @return array<int, array<string, mixed>> */
function otherSearchRows(string $q): array
{
    $page = test()->actingAs(otherViewer('persons.view'))->get(route('persons.index', ['q' => $q]))->assertOk()->viewData('page');

    return $page['props']['results']['data'];
}

it('finds a person by a spelling that only another file holds, in any word order', function (string $search) {
    $person = otherPerson('سمير خالد عبد الله', ['سمير خالد عبدالله الحداد']);
    otherPerson('ماجد نصر', ['ماجد نصر الله']);

    $rows = otherSearchRows($search);

    expect(array_column($rows, 'id'))->toBe([$person->id])
        ->and($rows[0]['full_name'])->toBe('سمير خالد عبد الله')
        ->and($rows[0]['other_names'])->toBe(['سمير خالد عبدالله الحداد']);
})->with([
    'the other spelling' => 'سمير خالد عبدالله الحداد',
    'reversed words' => 'الحداد عبدالله سمير',
    'a word only the other spelling holds' => 'الحداد',
]);

it('folds hamza and taa marbuta in the other spellings too', function () {
    $person = otherPerson('سامر يوسف', ['أسامة فاطمة الزهراء']);

    expect(array_column(otherSearchRows('اسامه فاطمه'), 'id'))->toBe([$person->id])
        ->and(array_column(otherSearchRows('إسامة'), 'id'))->toBe([$person->id]);
});

it('finds a short word that starts a word of an other spelling', function () {
    $person = otherPerson('سامر يوسف', ['سامر عز الدين']);

    expect(array_column(otherSearchRows('عز'), 'id'))->toBe([$person->id]);
});

it('does not find a person by an unrelated name', function () {
    otherPerson('سمير خالد', ['سمير خالد الحداد']);

    expect(otherSearchRows('منصور فريد'))->toBe([]);
});

it('keeps the approved name search working and shows no other names when the search is not a name', function () {
    $id = FakeNationalId::withChecksum();
    $person = otherPerson('سمير خالد', ['سمير خالد الحداد']);
    $person->forceFill(['national_id' => $id])->save();

    expect(array_column(otherSearchRows('خالد سمير'), 'id'))->toBe([$person->id])
        ->and(otherSearchRows($id)[0])->not->toHaveKey('other_names');
});

it('leaves the approved name and every other field alone', function () {
    $person = Person::factory()->create(['full_name' => 'سمير خالد', 'phone_primary' => null]);
    $before = Person::query()->whereKey($person->id)->first()->only(['full_name', 'search_name', 'phone_primary', 'updated_at']);
    SourceRecord::factory()->create(['person_id' => $person->id, 'raw_data' => ['الاسم' => 'سمير خالد الحداد']]);

    app(PersonOtherNamesService::class)->refresh([$person->id]);

    expect(Person::query()->whereKey($person->id)->first()->only(['full_name', 'search_name', 'phone_primary', 'updated_at']))->toEqual($before);
});

it('carries the rule to the case study list and the disbursement search', function () {
    $person = otherPerson('سمير خالد', ['سمير خالد الحداد']);
    $study = CaseStudy::factory()->create(['person_id' => $person->id]);
    CaseStudy::factory()->create();

    $listed = [];
    $this->actingAs(otherViewer('case_studies.view'))->get(route('case-studies.index', ['search' => 'الحداد']))->assertOk()
        ->assertInertia(function (Assert $page) use (&$listed) {
            $listed = array_column($page->toArray()['props']['studies']['data'], 'id');
        });
    expect($listed)->toBe([$study->id]);

    $this->actingAs(otherViewer('disbursements.view'))->get(route('disbursements.index', ['number' => 'الحداد سمير']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('kind', 'name')->where('card.id', $study->id));
});

it('shows the other names on the person page', function () {
    $person = otherPerson('سمير خالد', ['سمير خالد الحداد']);

    $this->actingAs(otherViewer('persons.view'))->get(route('persons.show', $person->id))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('person.other_names', ['سمير خالد الحداد']));
});

it('stores each distinct spelling once, drops the approved one and caps the list', function () {
    $spellings = ['سمير خالد', 'سمير  خالد', 'سمير خالد الحداد', 'سَمير خالد الحدّاد', 'أ ب'];
    foreach (range(1, 12) as $n) {
        $spellings[] = 'اسم'.str_repeat('ب', $n).' ثالث';
    }
    $person = otherPerson('سمير خالد', $spellings);

    expect($person->other_names)->toHaveCount(PersonOtherNamesService::MAX_NAMES)
        ->and($person->other_names[0])->toBe('سمير خالد الحداد')
        ->and($person->other_names)->not->toContain('سمير خالد')
        ->and(substr_count($person->other_search_names, 'الحداد'))->toBe(1);
});

it('drops the spelling that became the approved name and keeps the others', function () {
    $person = otherPerson('سمير خالد', ['سمير خالد الحداد', 'سمير خالد الزعيم']);

    $person->update(['full_name' => 'سمير خالد الحداد']);
    $person = $person->fresh();

    expect($person->other_names)->toBe(['سمير خالد الزعيم'])
        ->and(array_column(otherSearchRows('الزعيم'), 'id'))->toBe([$person->id]);
});

it('adds the old approved name when a file holds it', function () {
    $person = otherPerson('سمير خالد', ['سمير خالد', 'سمير خالد الحداد']);
    expect($person->other_names)->toBe(['سمير خالد الحداد']);

    $person->update(['full_name' => 'سمير خالد الحداد']);

    expect($person->fresh()->other_names)->toBe(['سمير خالد']);
});

it('leaves both columns empty when no file holds a different spelling after the change', function () {
    $person = otherPerson('سمير خالد', ['سمير خالد الحداد']);

    $person->update(['full_name' => 'سمير خالد الحداد']);
    $person = $person->fresh();

    expect($person->other_names)->toBeNull()->and($person->other_search_names)->toBeNull();
});

it('refreshes a batch with one read of the people and one of the rows', function () {
    $people = collect(range(1, 5))->map(fn (int $n) => otherPerson('سمير '.str_repeat('أ', $n + 2), ['سمير الحداد '.str_repeat('ب', $n + 2)]));
    Person::query()->update(['other_names' => null, 'other_search_names' => null]);

    DB::enableQueryLog();
    $totals = app(PersonOtherNamesService::class)->refresh($people->pluck('id')->all());
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($totals->changed)->toBe(5)->and($queries)->toBeLessThanOrEqual(6);
});

it('fills the existing data with the command: a dry run writes nothing and a real run twice changes nothing more', function () {
    $person = otherPerson('سمير خالد', ['سمير خالد الحداد']);
    Person::query()->update(['other_names' => null, 'other_search_names' => null]);
    $version = DataVersion::current();

    $this->artisan('persons:fill-other-names', ['--dry-run' => true])
        ->expectsOutputToContain('أفراد ستتغيّر أسماؤهم الأخرى: 1')->assertSuccessful();
    expect($person->fresh()->other_names)->toBeNull()->and(Activity::query()->where('log_name', AuditLogName::Import->value)->count())->toBe(0)
        ->and(DataVersion::current())->toBe($version);

    $this->artisan('persons:fill-other-names')->expectsOutputToContain('أفراد تغيّرت أسماؤهم الأخرى: 1')->assertSuccessful();
    expect($person->fresh()->other_names)->toBe(['سمير خالد الحداد'])->and(DataVersion::current())->toBeGreaterThan($version);

    $this->artisan('persons:fill-other-names')->expectsOutputToContain('أفراد تغيّرت أسماؤهم الأخرى: 0')->assertSuccessful();
    expect($person->fresh()->other_names)->toBe(['سمير خالد الحداد']);
});

it('writes one audit entry with totals only and no name', function () {
    otherPerson('سمير خالد', ['سمير خالد الحداد']);
    Person::query()->update(['other_names' => null, 'other_search_names' => null]);

    $this->artisan('persons:fill-other-names')->assertSuccessful();

    $entries = Activity::query()->where('log_name', AuditLogName::Import->value)->where('event', AuditEvent::Updated->value)->get();
    expect($entries)->toHaveCount(1)
        ->and($entries[0]->properties->toArray())->toEqualCanonicalizing(['action' => 'other_names_filled', 'scanned' => 1, 'with_other_names' => 1, 'changed' => 1])
        ->and(json_encode($entries[0]->properties))->not->toContain('الحداد');
});

it('computes the same normalized text the search column uses', function () {
    $person = otherPerson('سمير خالد', ['أسامة فاطمة']);

    expect($person->other_search_names)->toBe(ArabicNormalizer::forSearch('أسامة فاطمة'));
});
