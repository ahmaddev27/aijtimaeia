<?php

use App\Enums\RoleSource;
use App\Services\Import\HeaderDetector;
use App\Services\Import\ImportSheetException;
use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;

beforeEach(function () {
    $this->detector = app(HeaderDetector::class);
});

it('finds the header on rows 1, 2 and 3 and keeps the single-cell title above it', function (int $row) {
    $rows = [];
    for ($i = 1; $i < $row; $i++) {
        $rows[$i] = $i === 1 ? ['لجنة رقم 4'] : [];
    }
    $rows[$row] = ['م', 'الاسم', 'الهوية'];

    $layout = $this->detector->detect($rows, 'ورقة');

    expect($layout->headerRow)->toBe($row)
        ->and($layout->fieldColumns())->toBe([0 => 'seq', 1 => 'name', 2 => 'national_id'])
        ->and($layout->topRowText)->toBe($row > 1 ? 'لجنة رقم 4' : null);
})->with([1, 2, 3]);

it('fails loudly when no header is in the first rows', function () {
    $this->detector->detect([1 => ['لجنة'], 2 => ['abc', 'def'], 3 => ['الاسم', 'x']], 'ورقة');
})->throws(ImportSheetException::class);

it('does not accept a header placed on row 4', function () {
    $this->detector->detect([1 => ['x'], 2 => ['x'], 3 => ['x'], 4 => ['الاسم', 'الهوية']], 'ورقة');
})->throws(ImportSheetException::class);

it('needs the name column among the matched headers', function () {
    $this->detector->detect([1 => ['الهوية', 'الجوال', 'القاطع']], 'ورقة');
})->throws(ImportSheetException::class);

it('takes the national number column as the phone when the id column is present', function () {
    $layout = $this->detector->detect([1 => ['الاسم', 'الهوية', 'رقم الوطنية']], 'ورقة');

    expect($layout->headerColumns)->toBe([0 => 'name', 1 => 'national_id', 2 => 'phone_primary'])
        ->and($layout->pendingColumns)->toBe([]);
});

it('leaves the national number column to the content when alone', function () {
    $layout = $this->detector->detect([1 => ['الاسم', 'رقم الوطنية']], 'ورقة');

    expect($layout->pendingColumns)->toBe([1]);

    $phones = array_map(fn () => ['اسم', FakePhone::local()], range(1, 10));
    $done = $this->detector->completeFromContent($layout, $phones, RoleSource::Leadership);

    expect($done->contentColumns)->toBe([1 => 'phone_primary']);
});

it('resolves an untitled phone column by content', function () {
    $layout = $this->detector->detect([1 => ['الاسم', 'الهوية', '']], 'ورقة');
    $rows = array_map(fn () => ['اسم', FakeNationalId::withChecksum(), FakePhone::local()], range(1, 10));

    $done = $this->detector->completeFromContent($layout, $rows, RoleSource::Leadership);

    expect($done->contentColumns)->toBe([2 => 'phone_primary'])
        ->and($done->labels[2])->toBe('col_3');
});

it('reads an untitled text column as committee in the allowance file only', function (RoleSource $source, array $expected) {
    $layout = $this->detector->detect([1 => ['الاسم', 'الهوية']], 'ورقة');
    $rows = array_map(fn () => ['اسم', FakeNationalId::withChecksum(), 'لجنة الإغاثة'], range(1, 10));

    expect($this->detector->completeFromContent($layout, $rows, $source)->contentColumns)->toBe($expected);
})->with([
    'allowance' => [RoleSource::Allowance, [2 => 'committee']],
    'main' => [RoleSource::Main, []],
]);

it('warns and ignores a column whose content is mixed', function () {
    $layout = $this->detector->detect([1 => ['الاسم', 'رقم الوطنية']], 'ورقة');
    $rows = [['اسم', FakePhone::local()], ['اسم', 'نص'], ['اسم', 'نص آخر'], ['اسم', 'نص ثالث']];

    $done = $this->detector->completeFromContent($layout, $rows, RoleSource::Leadership);

    expect($done->contentColumns)->toBe([])
        ->and($done->warnings)->toBe(['column_ignored sheet=ورقة col=2']);
});

it('names a repeated organisational title org_title then org_title_2', function () {
    $layout = $this->detector->detect([1 => ['الاسم', 'المسمى التنظيمي', 'المسمى التنظيمي', 'المسمى التنظيمي']], 'ورقة');

    expect($layout->headerColumns)->toBe([0 => 'name', 1 => 'org_title', 2 => 'org_title_2'])
        ->and($layout->labels[2])->toBe('المسمى التنظيمي_2')
        ->and($layout->warnings)->toHaveCount(1);
});

it('matches headers after Arabic normalization', function () {
    $layout = $this->detector->detect([1 => ['الإسم', 'رقم  الهويّة', 'رقم جوال أساسي']], 'ورقة');

    expect($layout->headerColumns)->toBe([0 => 'name', 1 => 'national_id', 2 => 'phone_primary']);
});
