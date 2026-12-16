<?php

use App\Models\CaseStudy;
use App\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeNationalId;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

function dsApprover(): User
{
    Permission::findOrCreate('disbursements.view', 'web');

    return tap(User::factory()->create())->givePermissionTo('disbursements.view');
}

function dsSearchBox(string $input, array $extra = [])
{
    return test()->actingAs(dsApprover())->get(route('disbursements.index', ['number' => $input] + $extra));
}

it('finds the studies of a person by national id and lists them pending first, then newest', function () {
    $id = FakeNationalId::withChecksum();
    $person = Person::factory()->create(['national_id' => $id]);
    $old = CaseStudy::factory()->for($person)->create(['created_at' => now()->subDays(3)]);
    $done = CaseStudy::factory()->for($person)->disbursed()->create(['created_at' => now()]);
    $new = CaseStudy::factory()->for($person)->create(['created_at' => now()->subDay()]);
    CaseStudy::factory()->create(); // someone else

    dsSearchBox($id)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('disbursements/index')
        ->where('kind', 'national_id')
        ->where('card', null)
        ->where('results.total', 3)
        ->where('results.data.0.id', $new->id)
        ->where('results.data.1.id', $old->id)
        ->where('results.data.2.id', $done->id)
        ->has('results.data.0', fn (Assert $row) => $row
            ->hasAll(['id', 'person_name', 'national_id', 'number', 'letter_date', 'amount', 'currency', 'status', 'href'])
            ->etc()));
});

it('reads Arabic-Indic digits in an id', function () {
    $id = FakeNationalId::withChecksum();
    $person = Person::factory()->create(['national_id' => $id]);
    CaseStudy::factory()->for($person)->count(2)->create();
    $hindi = strtr($id, ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩']);

    dsSearchBox($hindi)->assertInertia(fn (Assert $page) => $page->where('results.total', 2));
});

it('opens the card directly when exactly one study matches', function () {
    $id = FakeNationalId::withChecksum();
    $study = CaseStudy::factory()->for(Person::factory()->create(['national_id' => $id]))->create();

    dsSearchBox($id)->assertInertia(fn (Assert $page) => $page
        ->where('card.id', $study->id)
        ->where('results', null));
});

it('shows an empty result for an id with no study and ignores deleted studies', function () {
    $id = FakeNationalId::withChecksum();
    CaseStudy::factory()->for(Person::factory()->create(['national_id' => $id]))->create()->delete();

    dsSearchBox($id)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('searched', true)
        ->where('card', null)
        ->where('results.total', 0));
});

it('pages the list 25 at a time', function () {
    $id = FakeNationalId::withChecksum();
    CaseStudy::factory()->for(Person::factory()->create(['national_id' => $id]))->count(27)->create();

    dsSearchBox($id)->assertInertia(fn (Assert $page) => $page
        ->where('results.total', 27)->where('results.last_page', 2)->has('results.data', 25));
    dsSearchBox($id, ['page' => 2])->assertInertia(fn (Assert $page) => $page
        ->where('results.current_page', 2)->has('results.data', 2));
    dsSearchBox($id, ['page' => 9])->assertInertia(fn (Assert $page) => $page
        ->where('results.current_page', 2)->has('results.data', 2));
});

it('keeps the outgoing number behaviour', function () {
    $study = CaseStudy::factory()->create(['outgoing_number' => 77, 'outgoing_year' => 2026]);

    dsSearchBox('77/2026')->assertInertia(fn (Assert $page) => $page
        ->where('kind', 'outgoing_number')->where('card.id', $study->id)->where('results', null));
});

it('rejects digits that are neither an outgoing number nor an id, in Arabic', function (string $input) {
    dsSearchBox($input)->assertSessionHasErrors(['number' => __('disbursements.validation.bad_digits')]);
})->with(['thirteen digits' => '1234567890123', 'twenty digits' => '12345678901234567890']);

it('rejects a one-letter name in Arabic', function () {
    dsSearchBox('ا')->assertSessionHasErrors(['number' => __('disbursements.validation.name_too_short')]);
});

it('answers 403 without disbursements.view', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('disbursements.index', ['number' => FakeNationalId::withChecksum()]))->assertForbidden();
});

it('still throttles the search', function () {
    $user = dsApprover();
    $this->actingAs($user);

    foreach (range(1, 60) as $ignored) {
        $this->get(route('disbursements.index'))->assertOk();
    }

    $this->get(route('disbursements.index'))->assertStatus(429);
    RateLimiter::clear((string) $user->getAuthIdentifier());
});
