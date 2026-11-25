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
