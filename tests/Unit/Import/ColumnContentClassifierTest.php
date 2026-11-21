<?php

use App\Services\Import\ColumnContentClassifier;
use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;

beforeEach(function () {
    $this->classifier = new ColumnContentClassifier;
});

it('classifies a phone column at the 80 percent threshold', function () {
    $cells = [...array_map(fn () => FakePhone::local(), range(1, 8)), 'لم تستلم', ''];

    expect($this->classifier->classify($cells, false))->toBe('phone_primary');
});

it('rejects a column below the threshold', function () {
    $cells = [...array_map(fn () => FakePhone::local(), range(1, 7)), 'لا', 'لا', 'لا'];

    expect($this->classifier->classify($cells, false))->toBeNull();
});

it('classifies nine digit ids', function () {
    $cells = array_map(fn () => FakeNationalId::withChecksum(), range(1, 10));

    expect($this->classifier->classify($cells, false))->toBe('national_id');
});

it('classifies non-numeric text as committee only when allowed', function (bool $allowed, ?string $expected) {
    $cells = array_fill(0, 10, 'لجنة الشباب');

    expect($this->classifier->classify($cells, $allowed))->toBe($expected);
})->with([[true, 'committee'], [false, null]]);

it('only looks at the first 200 non-empty cells', function () {
    $cells = [...array_fill(0, 200, 'لجنة'), ...array_map(fn () => FakePhone::local(), range(1, 300))];

    expect($this->classifier->classify($cells, true))->toBe('committee');
});

it('returns null for an empty column', function () {
    expect($this->classifier->classify(['', null, ' '], true))->toBeNull();
});
