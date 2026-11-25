<?php

use App\Models\CaseStudy;
use App\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function studyFilterViewer(): User
{
    Permission::findOrCreate('persons.view', 'web');

    return User::factory()->create()->givePermissionTo('persons.view');
}

function studyFilterTotal(array $params): int
{
    return test()->actingAs(studyFilterViewer())->get(route('persons.index', $params))->assertOk()->viewData('page')['props']['results']['total'];
}

it('finds the people who have a study in the chosen status, on its own', function () {
    CaseStudy::factory()->create();
    CaseStudy::factory()->disbursed()->create();
    CaseStudy::factory()->rejected()->create();
    Person::factory()->create();

    expect(studyFilterTotal(['case_study_status' => 'pending']))->toBe(1)
        ->and(studyFilterTotal(['case_study_status' => 'disbursed']))->toBe(1)
        ->and(studyFilterTotal(['case_study_status' => 'rejected']))->toBe(1);
});

it('counts a person with two studies once and ignores a deleted study', function () {
    $person = Person::factory()->create();
    CaseStudy::factory()->count(2)->create(['person_id' => $person->id]);
    CaseStudy::factory()->create()->delete();

    expect(studyFilterTotal(['case_study_status' => 'pending']))->toBe(1);
});

it('refuses an unknown status', function () {
    $this->actingAs(studyFilterViewer())->getJson(route('persons.index', ['case_study_status' => 'nope']))->assertUnprocessable();
});
