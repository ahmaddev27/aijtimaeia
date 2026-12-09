<?php

use App\Models\ExternalCase;
use App\Models\ExternalPerson;
use App\Models\Governorate;
use App\Models\Person;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeNationalId;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->alpha = Governorate::factory()->create();
    $this->north = Governorate::factory()->create();
});

function extLookup(mixed $test, $user, string $id)
{
    return $test->actingAs($user)->postJson(route('external-cases.lookup-person'), ['national_id' => $id]);
}

it('answers new for an unknown id', function () {
    extLookup($this, Ext::clerk($this->alpha), FakeNationalId::withChecksum())->assertOk()->assertJsonPath('state', 'new');
});

it('answers with the flag only for a structure member', function () {
    $member = Person::factory()->create(['full_name' => 'اسم عضو سري']);

    $response = extLookup($this, Ext::clerk($this->alpha), $member->national_id)->assertOk();

    expect(array_keys($response->json()))->toBe(['state', 'message'])
        ->and($response->json('state'))->toBe('structure')
        ->and($response->getContent())->not->toContain('اسم عضو سري');
});

it('prefills a known person and lists the previous and open requests', function () {
    $person = ExternalPerson::factory()->create(['governorate_id' => $this->alpha->id]);
    $open = ExternalCase::factory()->create(['external_person_id' => $person->id, 'governorate_id' => $this->alpha->id]);
    $done = ExternalCase::factory()->disbursed()->create(['external_person_id' => $person->id, 'governorate_id' => $this->alpha->id]);

    $response = extLookup($this, Ext::clerk($this->alpha), $person->national_id)->assertOk();

    expect($response->json('state'))->toBe('found')
        ->and($response->json('person.full_name'))->toBe($person->full_name)
        ->and($response->json('person.governorate_id'))->toBe($this->alpha->id)
        ->and(collect($response->json('previous_cases'))->pluck('is_open', 'id')->all())->toBe([$done->id => false, $open->id => true]);
});

it('hides a person of another governorate from a scoped user', function () {
    $person = ExternalPerson::factory()->create(['governorate_id' => $this->north->id, 'full_name' => 'اسم من محافظة أخرى']);
    ExternalCase::factory()->create(['external_person_id' => $person->id, 'governorate_id' => $this->north->id]);

    $response = extLookup($this, Ext::clerk($this->alpha), $person->national_id)->assertOk();

    expect(array_keys($response->json()))->toBe(['state', 'message'])
        ->and($response->json('state'))->toBe('other_governorate')
        ->and($response->getContent())->not->toContain('اسم من محافظة أخرى');
});

it('shows a person of any governorate to a holder of all_governorates', function () {
    $person = ExternalPerson::factory()->create(['governorate_id' => $this->north->id]);
    $user = Ext::user(['external_cases.create', 'external_cases.all_governorates']);

    extLookup($this, $user, $person->national_id)->assertOk()->assertJsonPath('state', 'found');
});

it('only lists the previous requests the user may reach', function () {
    $person = ExternalPerson::factory()->create(['governorate_id' => $this->alpha->id]);
    ExternalCase::factory()->create(['external_person_id' => $person->id, 'governorate_id' => $this->north->id]);

    extLookup($this, Ext::clerk($this->alpha), $person->national_id)->assertOk()->assertJsonPath('previous_cases', []);
});

it('rejects an unusable id with a validation error', function () {
    extLookup($this, Ext::clerk($this->alpha), 'abc')->assertStatus(422)->assertJsonValidationErrors('national_id');
});

it('forbids the lookup to a user who may not create', function () {
    extLookup($this, Ext::user(['external_cases.view'], $this->alpha), FakeNationalId::withChecksum())->assertForbidden();
});

it('forbids the lookup to a user with no governorate', function () {
    extLookup($this, Ext::clerk(null), FakeNationalId::withChecksum())->assertForbidden();
});
