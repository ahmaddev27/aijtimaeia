<?php

use App\Enums\MartyrRelativeKind;
use App\Services\Martyrs\MartyrFormData;

it('turns empty strings into null and types the values', function () {
    $data = MartyrFormData::fromArray([
        'full_name' => ' اسم ', 'org_area' => '', 'is_employed' => '1', 'salary' => '900', 'governorate_id' => '3',
    ]);

    expect($data->fields)->full_name->toBe('اسم')->org_area->toBeNull()->is_employed->toBeTrue()
        ->salary->toBe('900.00')->governorate_id->toBe(3)->birth_date->toBeNull();
});

it('empties what depends on another field', function () {
    $data = MartyrFormData::fromArray([
        'is_employed' => '0', 'employer' => 'جهة', 'rank' => 'region_member', 'rank_other' => 'مسمى',
        'marital_status' => 'single', 'spouses' => [['full_name' => 'أ']], 'children' => [['full_name' => 'ب']],
    ]);

    expect($data->fields)->employer->toBeNull()->rank_other->toBeNull()
        ->and($data->spouses)->toBe([])
        ->and($data->children)->toBe([]);
});

it('numbers the relative rows by kind', function () {
    $rows = MartyrFormData::fromArray([
        'marital_status' => 'married',
        'spouses' => [['full_name' => 'أ', 'is_alive' => '0']],
        'children' => [['full_name' => 'ب'], ['full_name' => 'ج']],
    ])->relativeRows();

    expect(array_column($rows, 'kind'))->toBe([MartyrRelativeKind::Spouse->value, MartyrRelativeKind::Child->value, MartyrRelativeKind::Child->value])
        ->and(array_column($rows, 'position'))->toBe([1, 1, 2])
        ->and($rows[0]['is_alive'])->toBeFalse();
});
