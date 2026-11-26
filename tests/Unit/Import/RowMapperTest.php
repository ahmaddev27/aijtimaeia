<?php

use App\Enums\RoleSource;
use App\Services\Import\RowMapperFactory;
use App\Services\Import\SheetLayout;
use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;

function mapperLayout(string $sheet = 'لجنة 3', ?string $top = null): SheetLayout
{
    return new SheetLayout(
        $sheet, 2, $top,
        [0 => 'name', 1 => 'national_id', 2 => 'phone_primary', 3 => 'org_title', 4 => 'org_title_2', 5 => 'gender', 6 => 'status'],
        [0 => 'الاسم', 1 => 'الهوية', 2 => 'رقم الوطنية', 3 => 'المسمى التنظيمي', 4 => 'المسمى التنظيمي_2', 5 => 'الجنس', 6 => 'الحالة'],
    );
}

/** @return list<mixed> */
function mapperCells(string $gender = 'ذكر', string $status = 'تم التحقق'): array
{
    return ['أحمد   علي', FakeNationalId::withChecksum(), FakePhone::local(), 'مسؤول', 'عضو', $gender, $status, 'extra'];
}

it('keeps original cells under headers, col_n for untitled, and the true row number', function () {
    $row = app(RowMapperFactory::class)->for(RoleSource::Leadership)->map(mapperLayout(), 7, mapperCells());

    expect($row->rowNumber)->toBe(7)
        ->and($row->sheet)->toBe('لجنة 3')
        ->and(array_keys($row->cells))->toBe(['الاسم', 'الهوية', 'رقم الوطنية', 'المسمى التنظيمي', 'المسمى التنظيمي_2', 'الجنس', 'الحالة', 'col_8'])
        ->and($row->fields['name'])->toBe('أحمد علي')
        ->and($row->fields['org_title_2'])->toBe('عضو')
        ->and($row->fields['is_verified'])->toBeTrue();
});

it('hashes the cleaned row content: stable across spacing, different across content', function () {
    $mapper = app(RowMapperFactory::class)->for(RoleSource::Main);
    $a = mapperCells();
    $b = $a;
    $b[0] = "أحمد\u{200F} علي ";
    $c = $a;
    $c[0] = 'غير';

    expect($mapper->map(mapperLayout(), 2, $a)->rowHash)
        ->toBe($mapper->map(mapperLayout(), 9, $b)->rowHash)
        ->not->toBe($mapper->map(mapperLayout(), 2, $c)->rowHash)
        ->toMatch('/^[0-9a-f]{64}$/');
});

it('marks verification only for the verified status', function (string $status, bool $expected) {
    $row = app(RowMapperFactory::class)->for(RoleSource::Main)->map(mapperLayout(), 2, mapperCells(status: $status));

    expect($row->fields['is_verified'])->toBe($expected);
})->with([['تم التحقق', true], ['غير محقق', false], ['', false]]);

it('skips a blank row', function () {
    expect(app(RowMapperFactory::class)->for(RoleSource::Main)->map(mapperLayout(), 5, ['', null, ' ']))->toBeNull();
});

it('takes the committee from the sheet, then the title text, never for the total sheet', function (string $sheet, ?string $top, ?string $expected) {
    $row = app(RowMapperFactory::class)->for(RoleSource::Leadership)->map(mapperLayout($sheet, $top), 3, mapperCells());

    expect($row->fields['committee'])->toBe($expected);
})->with([
    'sheet name' => ['لجنة 3', 'نص علوي', 'لجنة 3'],
    'total sheet with title' => ['كلي', 'نص علوي', 'نص علوي'],
    'total sheet' => ['كلي', null, null],
]);

it('drops a committee that the local settings say is not one, with hamza and taa marbuta folded', function () {
    config(['import.not_committees' => ['مجموعة تجريبية']]);
    $mapper = app(RowMapperFactory::class)->for(RoleSource::Leadership);

    expect($mapper->map(mapperLayout('مجموعه تجريبيه'), 3, mapperCells())->fields['committee'])->toBeNull()
        ->and($mapper->map(mapperLayout('لجنة 3'), 3, mapperCells())->fields['committee'])->toBe('لجنة 3');
});

it('maps genders only for the leadership source and warns on unknown values', function () {
    $mapper = app(RowMapperFactory::class)->for(RoleSource::Leadership);

    expect($mapper->map(mapperLayout(), 2, mapperCells('أنثى'))->fields['gender'])->toBe('female')
        ->and($mapper->map(mapperLayout(), 2, mapperCells('M'))->fields['gender'])->toBe('male')
        ->and($mapper->map(mapperLayout(), 2, mapperCells('؟؟'))->warnings)->toBe(['gender_unknown'])
        ->and(app(RowMapperFactory::class)->for(RoleSource::Main)->map(mapperLayout(), 2, mapperCells())->fields['gender'])->toBeNull();
});

it('keeps id cells raw for the normalizers', function () {
    $id = (float) FakeNationalId::withChecksum();
    $cells = mapperCells();
    $cells[1] = $id;

    $row = app(RowMapperFactory::class)->for(RoleSource::Main)->map(mapperLayout(), 2, $cells);

    expect($row->fields['national_id'])->toBe($id);
});
