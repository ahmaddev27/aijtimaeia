<?php

use App\Enums\IdStatus;
use App\Models\Committee;
use App\Models\DataReview;
use App\Models\Governorate;
use App\Models\ImportRun;
use App\Models\LookupAlias;
use App\Models\OrgTask;
use App\Models\Person;
use App\Models\PersonRole;
use App\Models\Region;
use App\Models\Sector;
use App\Models\SourceRecord;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('creates every model from its factory', function (string $model) {
    expect($model::factory()->create()->exists)->toBeTrue();
})->with([
    Governorate::class, Sector::class, Region::class, OrgTask::class, Committee::class, LookupAlias::class,
    Person::class, PersonRole::class, ImportRun::class, SourceRecord::class, DataReview::class,
]);

it('stores persons in the persons table with enum casts', function () {
    $person = Person::factory()->create()->fresh();

    expect($person->getTable())->toBe('persons')
        ->and($person->id_status)->toBe(IdStatus::Valid)
        ->and($person->national_id)->toMatch('/^\d{9}$/');
});

it('refuses a duplicate national id but allows many missing ones', function () {
    $first = Person::factory()->create();
    Person::factory()->count(2)->create(['national_id' => null]);

    expect(fn () => Person::factory()->create(['national_id' => $first->national_id]))
        ->toThrow(QueryException::class);
});

it('soft deletes persons', function () {
    $person = Person::factory()->create();
    $person->delete();

    expect(Person::count())->toBe(0)->and(Person::withTrashed()->count())->toBe(1);
});

it('treats a missing committee as a value in the role unique key', function () {
    $person = Person::factory()->create();
    $attributes = ['person_id' => $person->id, 'title' => 'x', 'title_normalized' => 'x', 'committee_id' => null];
    PersonRole::factory()->create($attributes);

    expect(fn () => PersonRole::factory()->create($attributes))->toThrow(QueryException::class);

    $committee = Committee::factory()->create();
    expect(PersonRole::factory()->create([...$attributes, 'committee_id' => $committee->id])->exists)->toBeTrue();
});

it('restricts deleting a governorate that has sectors', function () {
    $sector = Sector::factory()->create();

    expect(fn () => $sector->governorate->delete())->toThrow(QueryException::class);
});

it('nulls the structure on persons when a lookup value is deleted', function () {
    $task = OrgTask::factory()->create();
    $person = Person::factory()->create(['org_task_id' => $task->id]);
    $task->delete();

    expect($person->fresh()->org_task_id)->toBeNull();
});

it('cascades person deletion to roles and source records, and nulls the rest', function () {
    $person = Person::factory()->create();
    PersonRole::factory()->create(['person_id' => $person->id]);
    SourceRecord::factory()->create(['person_id' => $person->id]);
    $review = DataReview::factory()->create(['person_id' => $person->id]);

    $person->forceDelete();

    expect(PersonRole::count())->toBe(0)->and(SourceRecord::count())->toBe(1)
        ->and(SourceRecord::first()->person_id)->toBeNull()
        ->and($review->fresh()->person_id)->toBeNull();
});

it('cascades import run deletion to its source records', function () {
    $record = SourceRecord::factory()->create();
    $record->importRun->delete();

    expect(SourceRecord::count())->toBe(0);
});
