<?php

use App\Models\PersonRole;
use App\Repositories\Eloquent\EloquentPersonRoleRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ExplainAssertions;

uses(RefreshDatabase::class, ExplainAssertions::class);

beforeEach(fn () => PersonRole::factory()->count(60)->create());

// The duplicate check of a manual role: all four columns of the unique index, the committee through its generated key.
it('serves the duplicate check from the unique role index', function () {
    $role = PersonRole::query()->firstOrFail();
    $query = (new EloquentPersonRoleRepository)->matching($role->person_id, $role->source, $role->title_normalized, null);

    $this->assertNoFullScan($query);
    $this->assertUsesIndex($query, 'uq_person_roles_unique');
});

it('serves the lookup of one role of a person from the primary key', function () {
    $role = PersonRole::query()->firstOrFail();
    $query = (new EloquentPersonRoleRepository)->ofPerson($role->person_id, $role->id);

    $this->assertNoFullScan($query);
    $this->assertUsesIndex($query, 'PRIMARY');
});
