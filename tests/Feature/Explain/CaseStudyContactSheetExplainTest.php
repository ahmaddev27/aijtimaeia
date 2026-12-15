<?php

use App\Models\Person;
use App\Repositories\Eloquent\EloquentCaseStudyListRepository;
use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

beforeEach(fn () => $this->probe = ExplainDataset::seeded()->probe);

afterAll(fn () => ExplainDataset::purge());

it('reads the people of a chunk of the monthly sheet by primary key with explicit columns', function () {
    $query = Person::withTrashed()
        ->select(EloquentCaseStudyListRepository::CONTACT_COLUMNS)
        ->whereIn('id', [$this->probe['person_id'], $this->probe['person_id'] + 1, $this->probe['person_id'] + 2]);

    $this->assertAccessPath($query, 'persons', 'PRIMARY', ['range']);
});
