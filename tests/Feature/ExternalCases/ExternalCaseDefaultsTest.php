<?php

use App\Enums\ExternalCaseStatus;
use App\Models\ExternalCase;
use App\Models\ExternalPerson;
use App\Models\Governorate;
use App\Models\User;
use App\Repositories\Contracts\ExternalCaseRepository;
use App\Repositories\Contracts\ExternalPersonRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

it('gives a case created without a status the approved status in memory, so the policy can update it', function () {
    $governorate = Governorate::factory()->create();
    Permission::findOrCreate('external_cases.update', 'web');
    $user = User::factory()->create(['governorate_id' => $governorate->id])->givePermissionTo('external_cases.update');
    $attributes = ExternalCase::factory()->make(['governorate_id' => $governorate->id])->getAttributes();
    $attributes['external_person_id'] = ExternalPerson::factory()->create()->id;
    unset($attributes['status']);

    $case = app(ExternalCaseRepository::class)->create($attributes);

    expect($case->status)->toBe(ExternalCaseStatus::GovernorateApproved)
        ->and($user->can('update', $case))->toBeTrue();
});

it('finds a soft-deleted external person by national id', function () {
    $person = ExternalPerson::factory()->create();
    $person->delete();

    $found = app(ExternalPersonRepository::class)->findByNationalId($person->national_id);

    expect($found?->id)->toBe($person->id)->and($found->trashed())->toBeTrue();
});
