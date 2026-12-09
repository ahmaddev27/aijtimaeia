<?php

use App\Enums\ImportExclusionKind;
use App\Enums\RoleSource;
use App\Models\Person;
use App\Models\PersonImportExclusion;
use App\Repositories\Eloquent\EloquentImportExclusionRepository;
use App\Services\Import\ImportState;
use App\Services\Import\ImportStateLoader;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** The key the import reads must equal the one the services write, or a removal is silently forgotten. */
it('loads every written exclusion under the key the import builds', function () {
    $id = Person::factory()->create()->id;
    $repository = new EloquentImportExclusionRepository;
    $repository->remember($id, ImportExclusionKind::LeadershipFlag);
    $repository->remember($id, ImportExclusionKind::AllowanceFlag);
    $repository->remember($id, ImportExclusionKind::Role, RoleSource::Leadership, 'امين سر', 3);
    $repository->remember($id, ImportExclusionKind::Role, RoleSource::Allowance, 'امين سر');

    $state = new ImportState;
    (new ImportStateLoader)->load($state);

    $ours = array_values(array_filter(array_keys($state->exclusions), fn (string $key): bool => str_starts_with($key, $id.'|')));

    expect($ours)->toEqualCanonicalizing([
        ImportState::exclusionKey($id, 'leadership'),
        ImportState::exclusionKey($id, 'allowance'),
        ImportState::exclusionKey($id, 'role', 'leadership', 'امين سر', 3),
        ImportState::exclusionKey($id, 'role', 'allowance', 'امين سر', null),
    ]);
});

it('stores the same removal once however often it is remembered', function () {
    $id = Person::factory()->create()->id;
    $repository = new EloquentImportExclusionRepository;

    $repository->remember($id, ImportExclusionKind::Role, RoleSource::Leadership, 'امين سر', 3);
    $repository->remember($id, ImportExclusionKind::Role, RoleSource::Leadership, 'امين سر', 3);

    expect(PersonImportExclusion::query()->where('person_id', $id)->count())->toBe(1);
});

it('keeps the creation time when the same removal is remembered again', function () {
    $id = Person::factory()->create()->id;
    $repository = new EloquentImportExclusionRepository;
    $repository->remember($id, ImportExclusionKind::LeadershipFlag);
    PersonImportExclusion::query()->where('person_id', $id)->update(['created_at' => '2030-01-01 10:00:00', 'updated_at' => '2030-01-01 10:00:00']);

    $repository->remember($id, ImportExclusionKind::LeadershipFlag);
    $row = PersonImportExclusion::query()->where('person_id', $id)->sole();

    expect($row->created_at->toDateTimeString())->toBe('2030-01-01 10:00:00')
        ->and($row->updated_at->toDateTimeString())->not->toBe('2030-01-01 10:00:00');
});
