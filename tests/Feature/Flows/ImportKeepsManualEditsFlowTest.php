<?php

use App\Enums\DataReviewType;
use App\Enums\ImportExclusionKind;
use App\Models\DataReview;
use App\Models\Person;
use App\Models\PersonImportExclusion;
use App\Models\PersonRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

/** The import skips rows whose content did not change; forgetting the person's source rows makes them count as changed. */
function importAgain(ImportScenario $scenario, ?int $personId = null): void
{
    $personId === null || DB::table('source_records')->where('person_id', $personId)->delete();
    expect(Artisan::call('persons:import', $scenario->options()))->toBe(0);
}

function keptReviews(): int
{
    return DataReview::query()->where('type', DataReviewType::ManualEditKept->value)->count();
}

it('keeps a cleared flag and a deleted role removed when the import runs again, and tells the reviewers', function () {
    importAgain($this->scenario);
    $person = Person::query()->where('national_id', $this->scenario->idA)->firstOrFail();
    $roles = PersonRole::query()->where('person_id', $person->id)->where('source', 'leadership')->get();
    expect($person->is_leadership)->toBeTrue()->and($roles)->not->toBeEmpty();

    Permission::findOrCreate('persons.update', 'web');
    $user = User::factory()->create()->givePermissionTo('persons.update');
    $this->actingAs($user)->put(route('persons.update', $person), ['is_leadership' => false])->assertRedirect();
    foreach ($roles as $role) {
        $this->actingAs($user)->delete(route('persons.roles.destroy', [$person, $role]))->assertRedirect();
    }

    expect(PersonImportExclusion::query()->where('person_id', $person->id)->where('kind', ImportExclusionKind::Role->value)->count())->toBe($roles->count())
        ->and(PersonImportExclusion::query()->where('person_id', $person->id)->where('kind', ImportExclusionKind::LeadershipFlag->value)->count())->toBe(1);

    $reviewsBefore = keptReviews();
    $kept = $roles->count() + 1;
    importAgain($this->scenario, $person->id);

    expect($person->fresh()->is_leadership)->toBeFalse()
        ->and(PersonRole::query()->where('person_id', $person->id)->where('source', 'leadership')->exists())->toBeFalse()
        ->and(keptReviews())->toBeGreaterThanOrEqual($reviewsBefore + $kept);

    $afterFirst = keptReviews();
    importAgain($this->scenario, $person->id);
    expect(keptReviews())->toBe($afterFirst);

    $this->actingAs($user)->put(route('persons.update', $person), ['is_leadership' => true])->assertRedirect();
    expect(PersonImportExclusion::query()->where('person_id', $person->id)->where('kind', ImportExclusionKind::LeadershipFlag->value)->exists())->toBeFalse();

    importAgain($this->scenario, $person->id);
    expect($person->fresh()->is_leadership)->toBeTrue();
});
