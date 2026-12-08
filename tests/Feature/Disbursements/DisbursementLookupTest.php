<?php

use App\Models\CaseStudy;
use App\Models\Person;
use App\Models\User;
use App\Repositories\Contracts\CaseStudyRepository;
use App\Support\BusinessTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

function lookupUser(string ...$permissions): User
{
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    return tap(User::factory()->create())->givePermissionTo($permissions);
}

it('finds a study by number and year and shows its card', function () {
    $study = CaseStudy::factory()->create(['outgoing_number' => 15, 'outgoing_year' => 2026, 'amount' => 150, 'currency' => 'ILS']);

    $this->actingAs(lookupUser('disbursements.view'))
        ->get(route('disbursements.index', ['number' => '15/2026']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('disbursements/index')
            ->where('searched', true)
            ->where('card.id', $study->id)
            ->where('card.outgoing_number', '15/2026')
            ->where('card.currency', 'ILS')
            ->has('card.currencies', 2)
            ->where('card.status.value', 'pending'));
});

it('reads a bare number as the current business year and Hindi digits', function () {
    $study = CaseStudy::factory()->create(['outgoing_number' => 21, 'outgoing_year' => BusinessTime::year()]);
    $user = lookupUser('disbursements.view');

    foreach (['21', '٢١'] as $input) {
        $this->actingAs($user)->get(route('disbursements.index', ['number' => $input]))
            ->assertInertia(fn (Assert $page) => $page->where('card.id', $study->id));
    }
});

it('answers 200 with an empty card for a number that does not exist, is not a number or was deleted', function (string $input) {
    CaseStudy::factory()->create(['outgoing_number' => 30, 'outgoing_year' => 2026])->delete();

    $this->actingAs(lookupUser('disbursements.view'))
        ->get(route('disbursements.index', ['number' => $input]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('searched', true)->where('card', null));
})->with(['missing' => '999/2026', 'text' => 'abc', 'deleted' => '30/2026']);

it('shows the search form without a number', function () {
    $this->actingAs(lookupUser('disbursements.view'))->get(route('disbursements.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('searched', false)->where('card', null));
});

it('keeps responses with personal data out of caches', function () {
    CaseStudy::factory()->create(['outgoing_number' => 5, 'outgoing_year' => 2026]);

    $response = $this->actingAs(lookupUser('disbursements.view'))->get(route('disbursements.index', ['number' => '5/2026']));

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('answers 403 without disbursements.view', function () {
    $study = CaseStudy::factory()->create();
    $this->actingAs(User::factory()->create());

    $this->get(route('disbursements.index'))->assertForbidden();
    $this->get(route('disbursements.show', $study))->assertForbidden();
});

it('opens a card by id and 404s for a deleted or unknown study', function () {
    $study = CaseStudy::factory()->create(['outgoing_number' => 8, 'outgoing_year' => 2026]);
    $user = lookupUser('disbursements.view');

    $this->actingAs($user)->get(route('disbursements.show', $study))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('disbursements/card')->where('card.outgoing_number', '8/2026'));

    $study->delete();
    $this->get(route('disbursements.show', $study->id))->assertNotFound();
    $this->get(route('disbursements.show', 999999))->assertNotFound();
});

it('lists the previous letters and the person from the frozen snapshot', function () {
    $person = Person::factory()->create();
    CaseStudy::factory()->create(['person_id' => $person->id, 'person_snapshot' => ['full_name' => 'اسم قديم']]);
    $study = CaseStudy::factory()->create(['person_id' => $person->id, 'person_snapshot' => ['full_name' => 'اسم محفوظ']]);

    $this->actingAs(lookupUser('disbursements.view'))->get(route('disbursements.show', $study))
        ->assertInertia(fn (Assert $page) => $page
            ->where('card.person.name', 'اسم محفوظ')
            ->has('card.previous_letters', 1));
});

it('lists the newer studies of the person on the card of an older one, while the letter keeps the older ones only', function () {
    $person = Person::factory()->create();
    $older = CaseStudy::factory()->create(['person_id' => $person->id]);
    $newer = CaseStudy::factory()->disbursed()->create(['person_id' => $person->id]);
    CaseStudy::factory()->create();

    $this->actingAs(lookupUser('disbursements.view'))->get(route('disbursements.show', $older))
        ->assertInertia(fn (Assert $page) => $page
            ->has('card.previous_letters', 1)
            ->where('card.previous_letters.0.status_value', 'disbursed'));

    $repository = app(CaseStudyRepository::class);

    expect($repository->previousForPerson($person->id, $older->id, 50))->toHaveCount(0)
        ->and($repository->othersForPerson($person->id, $older->id, 50)->pluck('id')->all())->toBe([$newer->id])
        ->and($repository->othersForPerson($person->id, $newer->id, 50)->pluck('id')->all())->toBe([$older->id]);
});

it('offers only the actions the permission and the state allow', function () {
    $pending = CaseStudy::factory()->create();
    $done = CaseStudy::factory()->disbursed()->create();

    $this->actingAs(lookupUser('disbursements.view', 'disbursements.approve'));

    $this->get(route('disbursements.show', $pending))
        ->assertInertia(fn (Assert $page) => $page->where('card.actions', ['approve' => true, 'reject' => false, 'revert' => false]));
    $this->get(route('disbursements.show', $done))
        ->assertInertia(fn (Assert $page) => $page->where('card.actions', ['approve' => false, 'reject' => false, 'revert' => false]));
});

it('offers the revert to a super admin on a rejected study and shows who rejected it and why', function () {
    $admin = AuthorizationHelpers::superAdmin();
    $study = CaseStudy::factory()->rejected($admin->id)->create();

    $this->actingAs($admin)->get(route('disbursements.show', $study))
        ->assertInertia(fn (Assert $page) => $page
            ->where('card.actions.revert', true)
            ->where('card.rejected.reason', 'سبب الرفض')
            ->where('card.rejected.by', $admin->name));
});
