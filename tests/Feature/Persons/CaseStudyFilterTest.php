<?php

use App\Enums\CaseStudyStatus;
use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Models\Person;
use App\Models\User;
use App\Services\Export\Definitions\PersonsExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function studyFilterViewer(): User
{
    return studyFilterUser(['persons.view', 'case_studies.view']);
}

function studyFilterUser(array $permissions): User
{
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    return User::factory()->create()->givePermissionTo($permissions);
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

it('ignores the status filter for a user without case_studies.view, so it cannot reveal who has studies', function () {
    CaseStudy::factory()->create();
    Person::factory()->create();
    $viewer = studyFilterUser(['persons.view']);

    $total = $this->actingAs($viewer)->get(route('persons.index', ['case_study_status' => 'pending', 'q' => 'خالد']))
        ->assertOk()->viewData('page')['props'];

    expect($total['filters'])->not->toHaveKey('case_study_status');
});

it('does not reuse a filtered cached result for a user without case_studies.view', function () {
    $governorate = Governorate::factory()->create();
    $person = Person::factory()->create(['governorate_id' => $governorate->id]);
    Person::factory()->create(['governorate_id' => $governorate->id]);
    CaseStudy::factory()->create(['person_id' => $person->id]);
    $params = ['governorate_id' => $governorate->id, 'case_study_status' => 'pending'];

    $withPermission = $this->actingAs(studyFilterViewer())->get(route('persons.index', $params))->viewData('page')['props']['results']['total'];
    $without = $this->actingAs(studyFilterUser(['persons.view']))->get(route('persons.index', $params))->viewData('page')['props']['results']['total'];

    expect($withPermission)->toBe(1)->and($without)->toBe(2);
});

it('exports without the status filter for a user without case_studies.view and with it for a user who has both', function () {
    $person = Person::factory()->create(['full_name' => 'خالد سالم']);
    Person::factory()->create(['full_name' => 'خالد عمر']);
    CaseStudy::factory()->create(['person_id' => $person->id]);
    $input = ['q' => 'خالد', 'case_study_status' => 'pending'];
    $export = app(PersonsExport::class);

    $both = $export->criteria($input, studyFilterUser(['persons.view', 'persons.export', 'case_studies.view']));
    $exportOnly = $export->criteria($input, studyFilterUser(['persons.view', 'persons.export']));

    expect($both->query->filters->caseStudyStatus)->toBe(CaseStudyStatus::Pending)
        ->and($exportOnly->query->filters->caseStudyStatus)->toBeNull();
});

it('ignores a bad case_study_status in the export request without case_studies.view and rejects it with it', function () {
    Person::factory()->create(['full_name' => 'خالد سالم']);
    $query = ['type' => PersonsExport::KEY, 'q' => 'خالد', 'case_study_status' => 'not-a-status'];

    $this->actingAs(studyFilterUser(['persons.view', 'persons.export']))
        ->getJson(route('exports.download', $query))->assertSuccessful();
    $this->actingAs(studyFilterUser(['persons.view', 'persons.export', 'case_studies.view']))
        ->getJson(route('exports.download', $query))->assertUnprocessable()->assertJsonValidationErrors('case_study_status');
});
