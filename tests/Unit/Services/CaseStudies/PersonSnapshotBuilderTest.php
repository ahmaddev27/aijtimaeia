<?php

use App\Enums\Gender;
use App\Enums\IdStatus;
use App\Models\Governorate;
use App\Models\Person;
use App\Services\CaseStudies\PersonSnapshotBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('freezes the lookup names as text and uses the raw id when the id is not sound', function () {
    $governorate = Governorate::factory()->create();
    $person = Person::factory()->create([
        'national_id' => null,
        'national_id_raw' => '12345',
        'id_status' => IdStatus::InvalidFormat,
        'gender' => Gender::Female,
        'governorate_id' => $governorate->id,
    ]);

    $snapshot = app(PersonSnapshotBuilder::class)->build($person, 'مهمة تجريبية');

    expect($snapshot['national_id'])->toBe('12345')
        ->and($snapshot['id_status'])->toBe('invalid_format')
        ->and($snapshot['gender'])->toBe('female')
        ->and($snapshot['governorate'])->toBe($governorate->name)
        ->and($snapshot['sector'])->toBeNull()
        ->and($snapshot['task_title'])->toBe('مهمة تجريبية')
        ->and(array_keys($snapshot))->toBe([
            'national_id', 'id_status', 'full_name', 'gender', 'birth_date', 'marital_status', 'address',
            'phone_primary', 'governorate', 'sector', 'region', 'task_title',
        ]);
});

it('keeps the sector and region of the old snapshot when the person moved out of the study governorate', function (bool $same) {
    $old = Governorate::factory()->create();
    $person = Person::factory()->create(['governorate_id' => Governorate::factory()->create()->id]);
    $written = ['governorate' => $same ? $old->name : 'محافظة أخرى', 'sector' => 'قاطع تجريبي', 'region' => 'منطقة تجريبية'];

    $snapshot = app(PersonSnapshotBuilder::class)->build($person, null, $written, $old->id);

    expect($snapshot['governorate'])->toBe($old->name)
        ->and($snapshot['sector'])->toBe($same ? 'قاطع تجريبي' : null)
        ->and($snapshot['region'])->toBe($same ? 'منطقة تجريبية' : null);
})->with(['the snapshot names the study governorate' => [true], 'it names another one' => [false]]);

it('names the person fields two snapshots hold differently', function (array $old, array $new, array $fields) {
    expect(PersonSnapshotBuilder::changedFields($old, $new))->toBe($fields);
})->with([
    'the same in another key order' => [['gender' => 'male', 'sector' => 'أ'], ['sector' => 'أ', 'gender' => 'male'], []],
    'a missing key and an empty one' => [[], ['address' => null], []],
    'lookup names map to their columns' => [
        ['governorate' => 'أ', 'sector' => 'ب', 'region' => 'ج'],
        ['governorate' => 'د', 'sector' => null, 'region' => 'ه'],
        ['governorate_id', 'sector_id', 'region_id'],
    ],
    'the task title is not a field of the person' => [['task_title' => 'أ'], ['task_title' => 'ب'], []],
]);
