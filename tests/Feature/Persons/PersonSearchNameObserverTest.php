<?php

use App\Enums\IdStatus;
use App\Models\Person;
use App\Services\Import\DatabasePersonWriter;
use App\Services\Import\PersonState;
use App\Support\ArabicNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

const OBSERVER_NAMES = ['أحمد عبد الله إبراهيم', 'مَحمود  عبدُ الرحمن', 'فاطمة الزهراء محمد', 'سلمى ــ علي'];

it('computes search_name when a person is created', function () {
    $person = Person::factory()->create(['full_name' => 'أَحمد  عبد الله', 'search_name' => 'ignored']);

    expect($person->fresh()->search_name)->toBe(ArabicNormalizer::forSearch('أَحمد  عبد الله'));
});

it('recomputes search_name when the name changes and leaves it alone otherwise', function () {
    $person = Person::factory()->create(['full_name' => 'خالد سالم']);

    $person->update(['full_name' => 'إبراهيم يوسف']);
    expect($person->fresh()->search_name)->toBe(ArabicNormalizer::forSearch('إبراهيم يوسف'));

    $person->update(['address' => 'السهل']);
    expect($person->fresh()->search_name)->toBe(ArabicNormalizer::forSearch('إبراهيم يوسف'));
});

it('does not let mass assignment write search_name', function () {
    $person = Person::factory()->create(['full_name' => 'خالد سالم']);

    $person->fill(['search_name' => 'مكتوب يدويا'])->save();

    expect($person->fresh()->search_name)->toBe(ArabicNormalizer::forSearch('خالد سالم'));
});

it('gives the model observer and the import bulk upsert the same search_name', function () {
    $writer = new ReflectionMethod(DatabasePersonWriter::class, 'personRow');

    foreach (OBSERVER_NAMES as $index => $name) {
        $state = new PersonState($index, $index + 1, null, null, IdStatus::Missing, $name);
        $bulk = $writer->invoke(new DatabasePersonWriter, $state)['search_name'];

        expect(Person::factory()->create(['full_name' => $name])->fresh()->search_name)->toBe($bulk);
    }
});
