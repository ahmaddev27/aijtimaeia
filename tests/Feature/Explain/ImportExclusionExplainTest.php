<?php

use App\Enums\ImportExclusionKind;
use App\Models\Person;
use App\Repositories\Eloquent\EloquentImportExclusionRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ExplainAssertions;

uses(RefreshDatabase::class, ExplainAssertions::class);

beforeEach(function () {
    $repository = new EloquentImportExclusionRepository;
    Person::factory()->count(30)->create()->each(fn (Person $person) => $repository->remember($person->id, ImportExclusionKind::LeadershipFlag));
});

it('serves the forget of a flag removal from the unique index', function () {
    $personId = Person::query()->firstOrFail()->id;
    $query = (new EloquentImportExclusionRepository)->ofKind($personId, ImportExclusionKind::LeadershipFlag);

    $this->assertNoFullScan($query);
    $this->assertUsesIndex($query, 'uq_person_import_exclusions');
});
