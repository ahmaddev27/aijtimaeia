<?php

use App\Models\Person;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CaseStudyFormInput as Form;

uses(RefreshDatabase::class);

// The write routes need a body, so the shared route-permissions dataset cannot call them (guardedRoutesTestedElsewhere).
it('answers 403 to every create route without case_studies.create', function (string $route) {
    $user = Form::user(['persons.view', 'persons.create', 'persons.update']);
    $person = Person::factory()->create();

    $this->actingAs($user)
        ->postJson(route($route), [...Form::body($person->id, ['full_name' => $person->full_name]), 'national_id' => $person->national_id])
        ->assertForbidden();
})->with(['case-studies.store', 'case-studies.lookup-person', 'case-studies.close-names', 'case-studies.store-with-update']);

it('needs persons.update on the update route even with case_studies.create', function () {
    $person = Person::factory()->create();

    $this->actingAs(Form::user(['case_studies.create']))
        ->postJson(route('case-studies.store-with-update'), Form::body($person->id, ['full_name' => $person->full_name]))
        ->assertForbidden();
});

it('limits the lookup to 60 a minute per user', function () {
    $user = Form::user(['case_studies.create']);

    foreach (range(1, 60) as $_) {
        $this->actingAs($user)->postJson(route('case-studies.lookup-person'), ['national_id' => '1'])->assertOk();
    }

    $this->actingAs($user)->postJson(route('case-studies.lookup-person'), ['national_id' => '1'])->assertStatus(429);
});
