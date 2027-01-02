<?php

use App\Models\CaseStudy;
use App\Models\Person;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\Support\CaseStudyFormInput;
use Tests\Support\CommittedData;

// InnoDB FULLTEXT only sees committed rows, so the name search cannot run inside a rolled-back transaction.
uses(DatabaseTruncation::class);

beforeEach(fn () => CommittedData::track());
afterAll(fn () => CommittedData::purge());

it('offers close names of the structure without the person of the study', function () {
    $current = Person::factory()->create(['full_name' => 'محمود سالم التجريبي']);
    $other = Person::factory()->create(['full_name' => 'محمد سالم التجريبي']);
    $study = CaseStudy::factory()->create(['person_id' => $current->id]);

    $this->actingAs(CaseStudyFormInput::user(['case_studies.update']))
        ->postJson(route('case-studies.person.search', $study->id), ['name' => 'محمد سالم التجريبي'])
        ->assertOk()
        ->assertJsonCount(1, 'names')
        ->assertJsonPath('names.0.id', $other->id);
});
