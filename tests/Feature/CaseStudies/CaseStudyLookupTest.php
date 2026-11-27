<?php

use App\Enums\AuditLogName;
use App\Enums\Gender;
use App\Enums\IdStatus;
use App\Models\CaseStudy;
use App\Models\Person;
use App\Models\PersonRole;
use App\Support\NumericText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CaseStudyFormInput;
use Tests\Support\FakeNationalId;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

function formCreator()
{
    return CaseStudyFormInput::user(['case_studies.create']);
}

function lookupBody(string $nationalId): array
{
    return ['national_id' => $nationalId];
}

it('refuses the lookup without case_studies.create', function () {
    $this->actingAs(CaseStudyFormInput::user(['persons.view']))
        ->postJson(route('case-studies.lookup-person'), lookupBody(FakeNationalId::withChecksum()))
        ->assertForbidden();
});

it('finds a person by an id typed with Arabic-Indic digits and sends no-store', function () {
    $person = Person::factory()->create(['gender' => Gender::Male]);
    $indic = strtr($person->national_id, array_flip(array_slice(NumericText::DIGITS, 0, 10, true)));

    $this->actingAs(formCreator())->postJson(route('case-studies.lookup-person'), lookupBody($indic))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('state', 'found')
        ->assertJsonPath('person.id', $person->id)
        ->assertJsonPath('person.gender', 'male')
        ->assertJsonPath('person.address', null)
        ->assertJsonPath('message', null);
});

it('lists the previous letters and the pending study of the person without blocking', function () {
    $person = Person::factory()->create();
    CaseStudy::factory()->disbursed()->create(['person_id' => $person->id, 'outgoing_number' => 15, 'outgoing_year' => 2026, 'amount' => 200, 'currency' => 'ILS']);
    CaseStudy::factory()->create(['person_id' => $person->id]);

    $response = $this->actingAs(formCreator())->postJson(route('case-studies.lookup-person'), lookupBody($person->national_id))->assertOk();

    $response->assertJsonCount(2, 'previous_letters')->assertJsonCount(1, 'pending');
    $rows = collect($response->json('previous_letters'));
    $old = $rows->firstWhere('number', '15/2026');
    expect($old['currency'])->toBe('ILS')->and($old['status'])->toBe('disbursed')->and($old['amount'])->toBe('200.00');
});

it('does not list a soft-deleted study', function () {
    $person = Person::factory()->create();
    CaseStudy::factory()->create(['person_id' => $person->id])->delete();

    $this->actingAs(formCreator())->postJson(route('case-studies.lookup-person'), lookupBody($person->national_id))
        ->assertJsonCount(0, 'previous_letters')->assertJsonCount(0, 'pending');
});

it('builds the task title from the roles of the person', function () {
    $person = Person::factory()->create();
    PersonRole::factory()->create(['person_id' => $person->id, 'title' => 'مسؤول المنطقة']);
    PersonRole::factory()->create(['person_id' => $person->id, 'title' => 'عضو لجنة']);

    $this->actingAs(formCreator())->postJson(route('case-studies.lookup-person'), lookupBody($person->national_id))
        ->assertJsonPath('task_title', 'مسؤول المنطقة، عضو لجنة');
});

it('opens the manual path for an id that is not in the registry', function () {
    $this->actingAs(formCreator())->postJson(route('case-studies.lookup-person'), lookupBody(FakeNationalId::withChecksum()))
        ->assertOk()
        ->assertJsonPath('state', 'not_found')
        ->assertJsonPath('id_status.value', 'valid')
        ->assertJsonMissingPath('person');
});

it('computes and warns about an id that is not sound', function () {
    $this->actingAs(formCreator())->postJson(route('case-studies.lookup-person'), lookupBody(FakeNationalId::withChecksum(false)))
        ->assertJsonPath('state', 'not_found')
        ->assertJsonPath('id_status.value', IdStatus::InvalidChecksum->value)
        ->assertJsonPath('message', fn (string $message) => str_contains($message, 'غير سليم'));
});

it('answers a deleted person with a distinct result and no data', function () {
    $person = Person::factory()->create();
    $person->delete();

    $this->actingAs(formCreator())->postJson(route('case-studies.lookup-person'), lookupBody($person->national_id))
        ->assertOk()
        ->assertJsonPath('state', 'deleted')
        ->assertJsonMissingPath('person')
        ->assertJsonMissingPath('previous_letters');
});

it('rejects a lookup without an id', function () {
    $this->actingAs(formCreator())->postJson(route('case-studies.lookup-person'), [])->assertUnprocessable()->assertJsonValidationErrors('national_id');
});

it('opens the form empty, prefilled for a person, or 404 for a missing one', function () {
    $person = Person::factory()->create();
    $user = formCreator();

    $this->actingAs($user)->get(route('case-studies.create'))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $page) => $page->component('case-studies/create')->where('prefill', null)->has('options.housing_types', 6));

    $this->actingAs($user)->get(route('case-studies.create', ['person' => $person->id]))
        ->assertInertia(fn (Assert $page) => $page->where('prefill.state', 'found')->where('prefill.person.id', $person->id));

    $this->actingAs($user)->get(route('case-studies.create', ['person' => 999999]))->assertNotFound();
});

it('shows the create button on the person page only for case_studies.create', function () {
    $person = Person::factory()->create();
    $viewer = CaseStudyFormInput::user(['persons.view', 'case_studies.create']);

    $this->actingAs($viewer)->get(route('persons.show', $person))
        ->assertInertia(fn (Assert $page) => $page->where('auth.permissions', fn ($permissions) => collect($permissions)->contains('case_studies.create')));
});

it('records a person view for a found person, once within the dedupe window', function () {
    $person = Person::factory()->create();
    $user = formCreator();
    $this->actingAs($user);

    $this->postJson(route('case-studies.lookup-person'), lookupBody($person->national_id))->assertOk();
    $this->postJson(route('case-studies.lookup-person'), lookupBody($person->national_id))->assertOk();

    $row = Activity::query()->where('log_name', AuditLogName::PersonView->value)->sole();
    expect($row->subject_id)->toBe($person->id)->and($row->causer_id)->toBe($user->id);
});

it('records no view when the lookup finds nobody or a deleted person', function () {
    $deleted = Person::factory()->create();
    $deleted->delete();
    $this->actingAs(formCreator());

    $this->postJson(route('case-studies.lookup-person'), lookupBody(FakeNationalId::withChecksum()))->assertOk();
    $this->postJson(route('case-studies.lookup-person'), lookupBody($deleted->national_id))->assertOk();

    expect(Activity::query()->where('log_name', AuditLogName::PersonView->value)->count())->toBe(0);
});
