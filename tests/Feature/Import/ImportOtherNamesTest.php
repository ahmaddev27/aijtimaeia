<?php

use App\Models\Person;
use App\Support\ArabicNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ImportFixtures\ImportScenario;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['cache.default' => 'array']);
    $this->scenario = new ImportScenario;
});

afterEach(fn () => $this->scenario->cleanup());

it('records the other spellings of a person while it imports, and leaves the approved name alone', function () {
    expect(Artisan::call('persons:import', $this->scenario->options()))->toBe(0);

    $person = Person::query()->where('national_id', $this->scenario->idA)->firstOrFail();
    $incoming = $this->scenario->name(41);

    expect($person->full_name)->toBe($this->scenario->name(1))
        ->and($person->other_names)->toContain($incoming)
        ->and($person->other_names)->not->toContain($this->scenario->name(1))
        ->and($person->other_search_names)->toContain(ArabicNormalizer::forSearch($incoming));
});

it('leaves the people with one spelling empty', function () {
    expect(Artisan::call('persons:import', $this->scenario->options()))->toBe(0);

    $person = Person::query()->where('national_id', $this->scenario->idD)->firstOrFail();

    expect($person->other_names)->toBeNull()->and($person->other_search_names)->toBeNull();
});
