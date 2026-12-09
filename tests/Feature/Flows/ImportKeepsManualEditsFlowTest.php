<?php

use App\Enums\DataReviewType;
use App\Enums\ImportExclusionKind;
use App\Models\DataReview;
use App\Models\Person;
use App\Models\PersonImportExclusion;
use App\Models\PersonRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeViteManifest;
use Tests\Support\ImportFixtures\ImportScenario;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['cache.default' => 'array']);
    FakeViteManifest::install();
    $this->scenario = new ImportScenario;
});

afterEach(function () {
    $this->scenario->cleanup();
    FakeViteManifest::remove();
});

function importAgain(ImportScenario $scenario): void
{
    expect(Artisan::call('persons:import', $scenario->options()))->toBe(0);
}

function keptReviews(): int
{
    return DataReview::query()->where('type', DataReviewType::ManualEditKept->value)->count();
}

it('keeps a cleared flag and a deleted role removed when the import runs again, and tells the reviewers', function () {
    importAgain($this->scenario);
    $person = Person::query()->where('national_id', $this->scenario->idA)->firstOrFail();
    $role = PersonRole::query()->where('person_id', $person->id)->where('source', 'leadership')->firstOrFail();
    expect($person->is_leadership)->toBeTrue();

    Permission::findOrCreate('persons.update', 'web');
    $user = User::factory()->create()->givePermissionTo('persons.update');
    $this->actingAs($user)->put(route('persons.update', $person), ['is_leadership' => false])->assertRedirect();
    $this->actingAs($user)->delete(route('persons.roles.destroy', [$person, $role]))->assertRedirect();

    expect(PersonImportExclusion::query()->where('person_id', $person->id)->pluck('kind')->map(fn ($kind) => $kind->value)->sort()->values()->all())
        ->toBe([ImportExclusionKind::LeadershipFlag->value, ImportExclusionKind::Role->value]);

    $reviewsBefore = keptReviews();
    importAgain($this->scenario);

    expect($person->fresh()->is_leadership)->toBeFalse()
        ->and(PersonRole::query()->where('person_id', $person->id)->where('source', 'leadership')->exists())->toBeFalse()
        ->and(keptReviews())->toBe($reviewsBefore + 2);

    importAgain($this->scenario);
    expect(keptReviews())->toBe($reviewsBefore + 2);

    $this->actingAs($user)->put(route('persons.update', $person), ['is_leadership' => true])->assertRedirect();
    expect(PersonImportExclusion::query()->where('person_id', $person->id)->where('kind', ImportExclusionKind::LeadershipFlag->value)->exists())->toBeFalse();

    importAgain($this->scenario);
    expect($person->fresh()->is_leadership)->toBeTrue();
});
