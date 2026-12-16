<?php

use App\Services\Search\PersonColumns;
use App\Services\Search\PersonRowPresenter;

it('falls back to the default columns when nothing valid is saved', function (mixed $saved) {
    expect(PersonColumns::resolve($saved))->toBe(PersonColumns::DEFAULTS);
})->with([[null], [[]], ['x']]);

it('drops unknown names, keeps display order and forces the name in', function () {
    expect(PersonColumns::resolve(['sector', 'bogus', 'national_id']))->toBe(['full_name', 'national_id', 'sector']);
});

it('keeps only the id and the visible columns in a row', function () {
    $rows = [['id' => 1, 'full_name' => 'أ', 'national_id' => 'x', 'phone_primary' => 'y']];

    expect((new PersonRowPresenter)->only($rows, ['full_name', 'phone_primary']))
        ->toBe([['id' => 1, 'full_name' => 'أ', 'phone_primary' => 'y']]);
});

it('shows the task on screen by default', function () {
    expect(PersonColumns::DEFAULTS)->toContain('org_task');
});

it('adds the organisational columns to an export whatever the user hid, in display order', function () {
    expect(PersonColumns::forExport(['national_id', 'gender']))
        ->toBe(['full_name', 'national_id', 'gender', 'governorate', 'sector', 'region', 'org_task'])
        ->and(PersonColumns::resolve(['national_id', 'gender']))->toBe(['full_name', 'national_id', 'gender']);
});
