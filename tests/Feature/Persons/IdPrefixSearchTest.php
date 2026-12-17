<?php

use App\Models\CaseStudy;
use App\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

function prefixViewer(string ...$permissions): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
        $user->givePermissionTo($permission);
    }

    return $user;
}

/** An id that shares the first $shared digits with $id and differs at the next one. */
function prefixSibling(string $id, int $shared): string
{
    $next = $id[$shared] === '0' ? '1' : '0';

    return substr($id, 0, $shared).$next.substr($id, $shared + 1);
}

/** A valid fake id whose first three digits are not those of $other. */
function prefixStranger(string $other): string
{
    do {
        $id = FakeNationalId::withChecksum();
    } while (str_starts_with($id, substr($other, 0, 3)));

    return $id;
}

/** @return array<string, mixed> the page props of the persons search */
function prefixSearch(string $q): array
{
    return test()->actingAs(prefixViewer('persons.view'))->get(route('persons.index', ['q' => $q]))->assertOk()->viewData('page')['props'];
}

/** @return list<int> */
function prefixFound(string $q): array
{
    return array_column(prefixSearch($q)['results']['data'], 'id');
}

it('finds the person from the third digit on, and only the right people', function (int $digits) {
    $id = FakeNationalId::withChecksum();
    $target = Person::factory()->create(['national_id' => $id]);
    $sibling = Person::factory()->create(['national_id' => prefixSibling($id, 3)]);
    $stranger = Person::factory()->create(['national_id' => prefixStranger($id)]);

    $found = prefixFound(substr($id, 0, $digits));

    expect($found)->toContain($target->id)->and($found)->not->toContain($stranger->id);
    // The sibling shares only the first three digits: it matches the shorter prefixes and not the longer ones.
    expect(in_array($sibling->id, $found, true))->toBe($digits === 3);
})->with([3, 5, 8]);

it('asks for three digits and searches nothing for one or two', function (string $q) {
    Person::factory()->create(['national_id' => FakeNationalId::withChecksum()]);

    $props = prefixSearch($q);

    expect($props['searchError'])->toBeNull()
        ->and($props['results']['total'])->toBe(0)
        ->and($props['results']['data'])->toBe([])
        ->and($props['results']['hint'])->toBe('اكتب 3 أرقام على الأقل.');
})->with(['1', '12']);

it('finds people whose stored id has the wrong length', function () {
    $short = substr(FakeNationalId::withChecksum(), 0, 8);
    // A ten-digit query that starts with 05 is a phone number by design, so the long id must not start with it.
    do {
        $long = prefixStranger($short).'7';
    } while (str_starts_with($long, '05'));
    $shortPerson = Person::factory()->create(['national_id' => $short, 'id_status' => 'invalid_format']);
    $longPerson = Person::factory()->create(['national_id' => $long, 'id_status' => 'invalid_format']);

    expect(prefixFound($short))->toBe([$shortPerson->id])
        ->and(prefixFound($long))->toBe([$longPerson->id])
        ->and(prefixFound(substr($long, 0, 6)))->toBe([$longPerson->id]);
});

it('keeps nine digits an exact match and an unknown nine digits empty', function () {
    $id = FakeNationalId::withChecksum();
    $exact = Person::factory()->create(['national_id' => $id]);
    Person::factory()->create(['national_id' => $id.'7']);

    expect(prefixFound($id))->toBe([$exact->id])
        ->and(prefixFound(prefixStranger($id)))->toBe([]);
});

it('keeps 05 with three to eight digits a phone prefix', function () {
    $phone = FakePhone::local();
    $byPhone = Person::factory()->create(['phone_primary' => $phone, 'national_id' => FakeNationalId::withChecksum()]);
    Person::factory()->create(['national_id' => substr($phone, 0, 6).'123']);

    expect(prefixFound(substr($phone, 0, 6)))->toBe([$byPhone->id]);
});

it('cuts a short prefix at the cap and tells the user to type more', function () {
    config(['search.name_match_cap' => 2]);
    $id = FakeNationalId::withChecksum();
    Person::factory()->count(4)->sequence(
        ['national_id' => $id],
        ['national_id' => prefixSibling($id, 5)],
        ['national_id' => prefixSibling($id, 6)],
        ['national_id' => prefixSibling($id, 7)],
    )->create();

    $results = prefixSearch(substr($id, 0, 3))['results'];

    expect($results['total'])->toBe(2)
        ->and($results['data'])->toHaveCount(2)
        ->and($results['hint'])->toContain('اكتب أرقاماً أكثر');
});

it('reaches the case study list and the disbursement search', function () {
    $id = FakeNationalId::withChecksum();
    $person = Person::factory()->create(['national_id' => $id.'7']);
    $study = CaseStudy::factory()->create(['person_id' => $person->id]);
    CaseStudy::factory()->create();

    $listed = [];
    $this->actingAs(prefixViewer('case_studies.view'))->get(route('case-studies.index', ['search' => substr($id, 0, 5)]))->assertOk()
        ->assertInertia(function (Assert $page) use (&$listed) {
            $listed = array_column($page->toArray()['props']['studies']['data'], 'id');
        });
    expect($listed)->toBe([$study->id]);

    $this->actingAs(prefixViewer('disbursements.view'))->get(route('disbursements.index', ['number' => $id.'7']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('kind', 'national_id')->where('card.id', $study->id));
});
