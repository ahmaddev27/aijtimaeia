<?php

use App\Models\CaseStudy;
use App\Models\Person;
use App\Models\User;
use App\Support\ArabicNormalizer;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\Support\CommittedData;
use Tests\Support\FakeViteManifest;

// InnoDB FULLTEXT only sees committed rows, so this cannot run inside a rolled-back transaction.
uses(DatabaseTruncation::class);

beforeEach(function () {
    CommittedData::track();
    FakeViteManifest::install();
});
afterEach(fn () => FakeViteManifest::remove());
afterAll(fn () => CommittedData::purge());

function studyOf(string $name, int $count = 1): array
{
    $person = Person::factory()->create(['full_name' => $name, 'search_name' => ArabicNormalizer::forSearch($name)]);

    return CaseStudy::factory()->for($person)->count($count)->create()->all();
}

function nameSearch(string $input)
{
    Permission::findOrCreate('disbursements.view', 'web');
    $user = tap(User::factory()->create())->givePermissionTo('disbursements.view');

    return test()->actingAs($user)->get(route('disbursements.index', ['number' => $input]));
}

it('finds studies by name in any word order, any subset and with hamza variants', function (string $input) {
    studyOf('أحمد سهيل عبد الرحيم جبر', 2);
    studyOf('سامر يوسف خليل', 2);

    nameSearch($input)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('kind', 'name')->where('results.total', 2));
})->with(['hamza' => 'احمد جبر', 'reversed' => 'جبر احمد', 'subset' => 'عبد الرحيم', 'hamza on alef' => 'إحمد']);

it('opens the card when one study matches the name', function () {
    [$study] = studyOf('ماجد نصر الله');
    studyOf('سامر يوسف خليل', 2);

    nameSearch('نصر ماجد')->assertInertia(fn (Assert $page) => $page
        ->where('card.id', $study->id)->where('results', null));
});

it('shows an empty state for a name nobody has', function () {
    studyOf('سامر يوسف خليل', 2);

    nameSearch('زيدان')->assertInertia(fn (Assert $page) => $page
        ->where('searched', true)->where('card', null)->where('results.total', 0));
});
