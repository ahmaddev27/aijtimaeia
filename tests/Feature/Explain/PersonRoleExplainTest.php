<?php

use App\Models\PersonRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ExplainAssertions;

uses(RefreshDatabase::class, ExplainAssertions::class);

beforeEach(fn () => PersonRole::factory()->count(60)->create());

// The duplicate check of a manual role: all four columns of the unique index, the committee through its generated key.
it('serves the duplicate check from the unique role index', function () {
    $role = PersonRole::query()->firstOrFail();
    $query = PersonRole::query()
        ->select(['id'])
        ->where('person_id', $role->person_id)
        ->where('source', $role->source->value)
        ->where('title_normalized', $role->title_normalized)
        ->where('committee_key', 0);

    $this->assertNoFullScan($query);
    $this->assertUsesIndex($query, 'uq_person_roles_unique');
});

it('serves the lookup of one role of a person from the primary key', function () {
    $role = PersonRole::query()->firstOrFail();
    $query = PersonRole::query()->select(['id', 'person_id'])->where('person_id', $role->person_id)->whereKey($role->id);

    $this->assertNoFullScan($query);
    $this->assertUsesIndex($query, 'PRIMARY');
});
