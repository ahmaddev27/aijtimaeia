<?php

use App\Models\CaseStudy;
use App\Models\Person;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\Support\CaseStudyFormInput;
use Tests\Support\CommittedData;

uses(DatabaseTruncation::class);

beforeEach(fn () => CommittedData::track());
afterAll(fn () => CommittedData::purge());

it('picks a close name, corrects it and saves the study on the stored person', function () {
    $person = Person::factory()->create(['full_name' => 'محمود سالم التجريبي']);
    $user = CaseStudyFormInput::user(['case_studies.create', 'persons.update']);

    $id = $this->actingAs($user)
        ->postJson(route('case-studies.close-names'), ['name' => 'محمد سالم التجريبي'])
        ->json('names.0.id');
    $this->actingAs($user)->postJson(route('case-studies.lookup-person'), ['person_id' => $id])
        ->assertOk()->assertJsonPath('person.full_name', $person->full_name);
    $this->actingAs($user)
        ->post(route('case-studies.store-with-update'), CaseStudyFormInput::body($id, ['full_name' => 'محمد سالم التجريبي']))
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(Person::query()->count())->toBe(1)
        ->and($person->refresh()->full_name)->toBe('محمد سالم التجريبي')
        ->and(CaseStudy::query()->sole()->person_id)->toBe($person->id);
});
