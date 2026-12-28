<?php

use App\Models\CaseStudy;
use App\Models\Person;
use App\Models\Region;
use App\Models\Sector;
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

it('moves the chosen person to another governorate and drops the places under the old one', function () {
    $region = Region::factory()->create();
    $sector = Sector::query()->findOrFail($region->sector_id);
    $other = Sector::factory()->create();
    $person = Person::factory()->create([
        'governorate_id' => $sector->governorate_id,
        'sector_id' => $sector->id,
        'region_id' => $region->id,
        'address' => 'عنوان تجريبي',
    ]);
    $user = CaseStudyFormInput::user(['case_studies.create', 'persons.update']);

    $this->actingAs($user)
        ->post(route('case-studies.store-with-update'), CaseStudyFormInput::body($person->id, [
            'full_name' => $person->full_name,
            'governorate_id' => $other->governorate_id,
            'sector_id' => null,
            'region_id' => null,
            'address' => '',
        ]))
        ->assertRedirect()->assertSessionHasNoErrors();

    expect($person->refresh()->only(['governorate_id', 'sector_id', 'region_id', 'address']))->toBe([
        'governorate_id' => $other->governorate_id,
        'sector_id' => null,
        'region_id' => null,
        'address' => 'عنوان تجريبي',
    ]);
});

it('keeps the stored places when they arrive empty under the same governorate', function () {
    $sector = Sector::factory()->create();
    $person = Person::factory()->create(['governorate_id' => $sector->governorate_id, 'sector_id' => $sector->id]);
    $user = CaseStudyFormInput::user(['case_studies.create', 'persons.update']);

    $this->actingAs($user)
        ->post(route('case-studies.store-with-update'), CaseStudyFormInput::body($person->id, [
            'full_name' => $person->full_name,
            'governorate_id' => $sector->governorate_id,
            'sector_id' => null,
        ]))
        ->assertRedirect()->assertSessionHasNoErrors();

    expect($person->refresh()->sector_id)->toBe($sector->id);
});
