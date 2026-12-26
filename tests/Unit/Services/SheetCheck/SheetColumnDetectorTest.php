<?php

use App\Services\SheetCheck\RawSheet;
use App\Services\SheetCheck\SheetColumnDetector;
use App\Services\SheetCheck\SheetColumns;
use App\Support\NationalId;
use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;

/** @param  array<int, list<mixed>>  $rows */
function detectSheetColumns(array $rows, array $forced = []): SheetColumns
{
    $width = max(array_map(count(...), $rows));

    return app(SheetColumnDetector::class)->detect(new RawSheet($rows, $width), $forced);
}

/** By default an ID that cannot be read as a mobile number without its zero. */
function detectorId(string $first = '9'): string
{
    do {
        $id = FakeNationalId::withChecksum();
    } while (! str_starts_with($id, $first) || str_starts_with($id, '000'));

    return $id;
}

/** A mobile number that is no valid ID without its zero: one in ten would be. */
function detectorPhone(): string
{
    do {
        $phone = FakePhone::local();
    } while (NationalId::hasValidChecksum(substr($phone, 1)));

    return $phone;
}

it('reads a list with title rows, a side table, a total and signatures and no ID column', function () {
    $columns = detectSheetColumns([
        1 => ['كشف مساعدات تجريبي'],
        3 => ['م', 'الاسم', 'المحافظة', 'المرسل', 'المبلغ', 'التاريخ', null, 'البيان', 'العدد'],
        4 => [1, 'سامر خالد التجريبي', 'محافظة السهل', 'جهة المثال', '100 دولار', '01-03-2025', null, 'ملخص أول', 2],
        5 => [2, 'هدى سالم المثال', 'محافظة السهل', 'جهة المثال', '200 دولار', '01-03-2025', null, 'ملخص ثان', 3],
        6 => [3, 'رامي وليد النموذج', 'محافظة الجبل', 'جهة المثال', '100 دولار', '02-03-2025'],
        7 => [4, 'ليلى ماهر العينة', 'محافظة الجبل', 'جهة المثال', '100 دولار', '02-03-2025'],
        9 => [null, 'المجموع', null, null, '500 دولار'],
        11 => [null, 'رئيس اللجنة'],
    ]);

    expect($columns->headerRow)->toBe(3)
        ->and($columns->serial)->toBe(0)
        ->and($columns->chosen())->toBe(['name' => 1, 'id' => null, 'governorate' => 2, 'amount' => 4, 'currency' => null, 'date' => 5])
        ->and($columns->list[1])->toBe([
            'index' => 1,
            'letter' => 'B',
            'header' => 'الاسم',
            'samples' => ['سامر خالد التجريبي', 'هدى سالم المثال', 'رامي وليد النموذج'],
        ]);
});

it('takes a single column of names without a header', function () {
    $columns = detectSheetColumns([
        1 => ['سامر خالد التجريبي'],
        2 => ['هدى سالم المثال'],
        3 => ['رامي وليد النموذج'],
    ]);

    expect($columns->headerRow)->toBeNull()
        ->and($columns->name)->toBe(0)
        ->and($columns->id)->toBeNull();
});

it('finds the columns in any order by their headers', function () {
    $columns = detectSheetColumns([
        1 => ['تاريخ الصرف', 'المبلغ', 'العملة', 'اسم المستفيد رباعي', 'رقم الهوية'],
        2 => ['01-03-2025', 100, 'دولار', 'سامر خالد سالم التجريبي', detectorId()],
        3 => ['02-03-2025', 200, 'دولار', 'هدى سالم وليد المثال', detectorId()],
    ]);

    expect($columns->chosen())->toBe(['name' => 3, 'id' => 4, 'governorate' => null, 'amount' => 1, 'currency' => 2, 'date' => 0]);
});

it('knows IDs as numbers that lost a zero, as text and in Arabic digits', function () {
    $columns = detectSheetColumns([
        1 => ['سامر خالد التجريبي', (int) detectorId('0')],
        2 => ['هدى سالم المثال', detectorId()],
        3 => ['رامي وليد النموذج', strtr(detectorId(), ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩'])],
    ]);

    expect($columns->id)->toBe(1)
        ->and($columns->name)->toBe(0);
});

it('never takes a phone column as the ID, even under a header that may mean one', function () {
    $columns = detectSheetColumns([
        1 => ['الاسم', 'رقم الجوال', 'رقم الوطنية'],
        2 => ['سامر خالد التجريبي', detectorPhone(), (int) detectorPhone()],
        3 => ['هدى سالم المثال', detectorPhone(), (int) detectorPhone()],
    ]);

    expect($columns->id)->toBeNull()
        ->and($columns->name)->toBe(0);
});

it('tells IDs that start like a mobile number by their check digits', function () {
    $people = [
        2 => ['سامر خالد التجريبي', detectorId('5')],
        3 => ['هدى سالم المثال', (int) detectorId('5')],
        4 => ['رامي وليد النموذج', detectorId('5')],
    ];

    expect(detectSheetColumns([1 => ['الاسم', 'رقم الهوية']] + $people)->id)->toBe(1)
        ->and(detectSheetColumns($people)->id)->toBe(1);
});

it('never takes a serial column as the ID', function () {
    $columns = detectSheetColumns([
        1 => [1, 'سامر خالد التجريبي'],
        2 => [2, 'هدى سالم المثال'],
        3 => [3, 'رامي وليد النموذج'],
    ]);

    expect($columns->id)->toBeNull()
        ->and($columns->serial)->toBe(0)
        ->and($columns->name)->toBe(1);
});

it('keeps the serial column of a list that was sorted after numbering', function () {
    $columns = detectSheetColumns([
        1 => ['الرقم', 'الاسم'],
        2 => [3, 'سامر خالد التجريبي'],
        3 => [1, 'هدى سالم المثال'],
        4 => [2, 'رامي وليد النموذج'],
    ]);

    expect($columns->serial)->toBe(0);
});

it('prefers the serial header that counts up over one that does not', function () {
    $columns = detectSheetColumns([
        1 => ['الرقم', 'م', 'الاسم'],
        2 => [5012, 1, 'سامر خالد التجريبي'],
        3 => [4877, 2, 'هدى سالم المثال'],
        4 => [6120, 3, 'رامي وليد النموذج'],
    ]);

    expect($columns->serial)->toBe(1);
});

it('never takes a column of text as the serial, whatever its header says', function () {
    $columns = detectSheetColumns([
        1 => ['الرقم', 'الاسم'],
        2 => ['ب/12', 'سامر خالد التجريبي'],
        3 => ['ب/13', 'هدى سالم المثال'],
    ]);

    expect($columns->serial)->toBeNull();
});

it('does not take a repeated place or sender text as the name', function () {
    $columns = detectSheetColumns([
        1 => ['محافظة السهل', 'سامر خالد التجريبي'],
        2 => ['محافظة السهل', 'هدى سالم المثال'],
        3 => ['محافظة السهل', 'رامي وليد النموذج'],
    ]);

    expect($columns->name)->toBe(1);
});

it('never takes a column about somebody else as the name or the ID', function () {
    $columns = detectSheetColumns([
        1 => ['اسم الزوجة', 'هوية الزوجة', 'الاسم الكامل'],
        2 => ['منى سعيد العينة', detectorId(), 'سامر خالد التجريبي'],
        3 => ['دعاء فادي المثال', detectorId(), 'رامي وليد النموذج'],
    ]);

    expect($columns->name)->toBe(2)
        ->and($columns->id)->toBeNull();
});

it('takes a row with two header words as the header when no listed header is there', function () {
    $columns = detectSheetColumns([
        1 => ['كشف تجريبي'],
        2 => ['المستفيدين', 'المحافظة', 'المبلغ'],
        3 => ['سامر خالد التجريبي', 'محافظة السهل', 100],
    ]);

    expect($columns->headerRow)->toBe(2)
        ->and($columns->name)->toBe(0);
});

it('lets the user choose a column or switch one off, and gives that column to nobody else', function () {
    $rows = [
        1 => ['الاسم', 'المحافظة', 'المبلغ'],
        2 => ['سامر خالد التجريبي', 'محافظة السهل', 100],
    ];

    $forced = detectSheetColumns($rows, ['id' => 0, 'amount' => SheetColumns::NONE, 'date' => 9]);

    expect($forced->id)->toBe(0)
        ->and($forced->name)->toBeNull()
        ->and($forced->amount)->toBeNull()
        ->and($forced->date)->toBeNull()
        ->and($forced->governorate)->toBe(1)
        ->and(detectSheetColumns($rows, ['name' => SheetColumns::NONE])->usable())->toBeFalse();
});
