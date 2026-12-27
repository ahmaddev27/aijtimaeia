<?php

use App\Enums\SavedListKind;
use App\Services\Import\CaseStudies\CaseImportLookups;
use App\Services\SheetCheck\RawSheet;
use App\Services\SheetCheck\SheetCheckException;
use App\Services\SheetCheck\SheetColumns;
use App\Services\SheetCheck\SheetFile;
use App\Services\SheetCheck\SheetProfileColumns;
use App\Services\SheetCheck\SheetRow;
use App\Services\SheetCheck\SheetRowParser;
use Mockery\MockInterface;
use Tests\Support\FakeNationalId;

/**
 * @param  array<int, list<mixed>>  $rows
 * @param  array<string, int>  $roles  role => column, plus 'header' for the header row
 * @return array{rows: list<SheetRow>, ignored: list<array{row: int, text: string}>, ignoredCount: int}
 */
function parseSheetRows(array $rows, array $roles, ?SheetProfileColumns $profile = null): array
{
    $columns = new SheetColumns(
        $roles['header'] ?? null,
        $roles['name'] ?? null,
        $roles['id'] ?? null,
        $roles['serial'] ?? null,
        $roles['governorate'] ?? null,
        $roles['amount'] ?? null,
        $roles['currency'] ?? null,
        $roles['date'] ?? null,
        [],
    );

    return app(SheetRowParser::class)->parse(new RawSheet($rows, 10), $columns, $profile);
}

beforeEach(function () {
    $this->mock(CaseImportLookups::class, function (MockInterface $lookups) {
        $lookups->shouldReceive('resolve')->andReturnUsing(fn (?string $governorate): array => [
            'governorate_id' => $governorate === 'محافظة السهل' ? 7 : null,
            'sector_id' => null,
            'region_id' => null,
            'errors' => [],
        ]);
    });
});

it('keeps the people of a list and reports its total and signatures', function () {
    $parsed = parseSheetRows([
        1 => ['كشف مساعدات تجريبي'],
        2 => ['م', 'الاسم', 'المحافظة', 'المبلغ', 'التاريخ'],
        3 => [1, 'سامر خالد التجريبي', 'محافظة السهل', '100 دولار', '01-03-2025', 'جدول جانبي'],
        4 => ['م', 'الاسم', 'المحافظة', 'المبلغ', 'التاريخ'],
        5 => [2, 'هدى سالم المثال', 'محافظة الجبل', '1,500 شيكل', new DateTimeImmutable('2025-03-02')],
        6 => [null, null, null, null, null, 'جدول جانبي'],
        7 => [null, 'المجموع', null, '1600'],
        8 => [null, 'رئيس اللجنة:'],
        9 => [null, null, 'أمين الصندوق'],
        10 => [null, 'ملاحظة أولى'],
    ], ['header' => 2, 'serial' => 0, 'name' => 1, 'governorate' => 2, 'amount' => 3, 'date' => 4]);

    expect(array_column($parsed['rows'], 'row'))->toBe([3, 5])
        ->and(array_column($parsed['ignored'], 'row'))->toBe([1, 7, 8, 9, 10])
        ->and($parsed['ignoredCount'])->toBe(5);

    [$first, $second] = $parsed['rows'];
    expect([$first->serial, $first->name, $first->governorateId, $first->amount, $first->currency, $first->date])
        ->toBe(['1', 'سامر خالد التجريبي', 7, '100.00', 'USD', '2025-03-01'])
        ->and([$second->governorateId, $second->amount, $second->currency, $second->date])
        ->toBe([null, '1500.00', 'ILS', '2025-03-02'])
        ->and($first->idState)->toBe(SheetRow::ID_NONE);
});

it('keeps a name that only starts like a signature or a total', function (string $name) {
    $parsed = parseSheetRows([1 => [$name]], ['name' => 0]);

    expect($parsed['rows'])->toHaveCount(1)
        ->and($parsed['ignored'])->toBe([]);
})->with(['اعتماد', 'اعتماد سالم المثال', 'المحاسب سامر التجريبي', 'توقيع رامي', 'سامر المجموع']);

it('keeps a short unnumbered name that has payment data', function () {
    $parsed = parseSheetRows([
        1 => [null, 'سامر التجريبي', 100],
        2 => [null, 'هدى المثال'],
    ], ['serial' => 0, 'name' => 1, 'amount' => 2]);

    expect(array_column($parsed['rows'], 'row'))->toBe([1])
        ->and(array_column($parsed['ignored'], 'row'))->toBe([2]);
});

it('does not take the count under the list as a person', function () {
    $parsed = parseSheetRows([
        1 => [1, 'سامر خالد التجريبي', null, 100, 'دولار', '01-03-2025'],
        2 => [null, 'العدد الكلي', null, 111],
    ], ['serial' => 0, 'name' => 1, 'amount' => 3, 'currency' => 4, 'date' => 5]);

    expect(array_column($parsed['rows'], 'row'))->toBe([1])
        ->and(array_column($parsed['ignored'], 'row'))->toBe([2]);
});

it('ignores a short unnumbered text with only words in the amount column', function () {
    $parsed = parseSheetRows([
        1 => [1, 'سامر خالد التجريبي', 100],
        2 => [null, 'تنبيه أول', 'يتم الصرف بعد مراجعة اللجنة'],
    ], ['serial' => 0, 'name' => 1, 'amount' => 2]);

    expect(array_column($parsed['rows'], 'row'))->toBe([1])
        ->and(array_column($parsed['ignored'], 'row'))->toBe([2]);
});

it('keeps a short unnumbered name whose amount cell is payment data', function (string $amount) {
    $parsed = parseSheetRows([
        1 => [1, 'سامر خالد التجريبي', 100],
        2 => [null, 'هدى المثال', $amount],
    ], ['serial' => 0, 'name' => 1, 'amount' => 2]);

    expect(array_column($parsed['rows'], 'row'))->toBe([1, 2])
        ->and($parsed['ignored'])->toBe([]);
})->with(['50 دينار', '?', '؟']);

it('treats the rows before the first table row as titles only without a header', function () {
    $table = parseSheetRows([
        1 => ['كشف تجريبي'],
        2 => ['سامر التجريبي', 100],
        3 => ['هدى المثال'],
    ], ['name' => 0, 'amount' => 1]);
    $single = parseSheetRows([1 => ['سامر التجريبي'], 2 => ['هدى المثال']], ['name' => 0]);

    expect(array_column($table['rows'], 'row'))->toBe([2, 3])
        ->and($table['ignored'])->toBe([['row' => 1, 'text' => 'كشف تجريبي']])
        ->and($single['rows'])->toHaveCount(2);
});

it('reads every state of the ID cell', function () {
    $valid = FakeNationalId::withChecksum();
    $bad = FakeNationalId::withChecksum(false);
    do {
        $zero = FakeNationalId::withChecksum();
    } while (! str_starts_with($zero, '0') || str_starts_with($zero, '000'));

    $rows = parseSheetRows([
        1 => ['سامر التجريبي', $valid],
        2 => ['هدى المثال', (int) $zero],
        3 => ['رامي النموذج', $bad],
        4 => ['ليلى العينة', 'لا يوجد'],
        5 => [null, $valid],
        6 => [null, '123'],
    ], ['name' => 0, 'id' => 1]);

    expect(array_map(fn (SheetRow $row): array => [$row->id, $row->idState], $rows['rows']))->toBe([
        [$valid, SheetRow::ID_VALID],
        [$zero, SheetRow::ID_PADDED],
        [$bad, SheetRow::ID_BAD_CHECK],
        [null, SheetRow::ID_UNUSABLE],
        [$valid, SheetRow::ID_VALID],
    ])
        ->and($rows['rows'][4]->name)->toBeNull()
        ->and($rows['rows'][4]->key)->toBe('')
        ->and(array_column($rows['ignored'], 'row'))->toBe([6]);
});

it('takes the currency of its own column before the sign beside the amount', function () {
    $row = parseSheetRows([1 => ['سامر التجريبي', '$50', 'شيكل']], ['name' => 0, 'amount' => 1, 'currency' => 2])['rows'][0];

    expect([$row->amount, $row->currency])->toBe(['50.00', 'ILS']);
});

it('lists only the first ignored rows and counts them all', function () {
    $rows = array_fill(1, SheetFile::MAX_IGNORED + 5, [null, 100]);

    $parsed = parseSheetRows($rows, ['name' => 0, 'amount' => 1]);

    expect($parsed['ignored'])->toHaveCount(SheetFile::MAX_IGNORED)
        ->and($parsed['ignoredCount'])->toBe(SheetFile::MAX_IGNORED + 5);
});

it('refuses more people than one check takes', function () {
    $rows = array_fill(1, SheetFile::MAX_PEOPLE + 1, ['سامر التجريبي']);

    expect(fn () => parseSheetRows($rows, ['name' => 0]))
        ->toThrow(SheetCheckException::class, __('sheet_check.errors.too_many_rows', ['max' => SheetFile::MAX_PEOPLE]));
});

it('does not take the title of a group in a saved list for a person', function (string $title) {
    $rows = [
        1 => ['الاسم', 'المهمة'],
        2 => ['سامر خالد التجريبي', 'حارس'],
        3 => [$title],
        4 => ['أسماء سالم المثال'],
    ];
    $roles = ['header' => 1, 'name' => 0];

    $list = parseSheetRows($rows, $roles, SheetProfileColumns::savedList(SavedListKind::Martyrs));

    expect(array_column($list['rows'], 'row'))->toBe([2, 4])
        ->and($list['ignored'])->toBe([['row' => 3, 'text' => $title]])
        ->and(array_column(parseSheetRows($rows, $roles)['rows'], 'row'))->toBe([2, 3, 4]);
})->with([
    'محافظة السهل الشرقي', 'المحافظة: السهل', 'شهداء عام 2025', 'كشف أسماء الشهداء', 'أسماء الشهداء',
    'كشوفات المحافظة', 'سجل العائلة الكريمة', 'الدفعة الثانية', 'أولاً: المنطقة الشرقية', 'شهيدات المنطقة', 'جرحى العائلة',
    'عائلة المثال', 'ذوي الشهداء', 'معركة السهل', 'جمعية السهل الخيرية', 'مؤسسة السهل', 'توقيع المسؤول', 'ملاحظات اللجنة',
    'أسماء الجرحى', 'أسماء المستفيدين', 'أمين السر: سامر التجريبي', 'رئيس الجمعية', 'المدير العام', 'مدير المؤسسة',
    'نائب المدير', 'عضو اللجنة', 'مسؤول المنطقة', 'بسم الله الرحمن الرحيم', 'رحمهم الله جميعاً', 'المجد للشهداء', 'الفاتحة',
    'مع فائق الاحترام', '2- كشف الجرحى', 'قاطع السهل الشمالي', 'وحدة السهل الخاصة', 'مسجد السهل الكبير', 'شارع المثال الأول',
]);

it('keeps a person of a saved list whose name looks like a title', function (string $name) {
    $list = parseSheetRows([1 => [$name]], ['name' => 0], SheetProfileColumns::savedList(SavedListKind::Martyrs));

    expect(array_column($list['rows'], 'name'))->toBe([$name])
        ->and($list['ignored'])->toBe([]);
})->with([
    'أسماء سالم المثال', 'اعتماد سالم المثال', 'إسراء سالم المثال', 'أمين سالم المثال', 'بيان سالم المثال',
    'سرية سالم المثال', 'السيد سالم المثال',
]);

it('keeps a person of a saved list whose ID stands beside a name that reads like a title', function () {
    $rows = parseSheetRows(
        [1 => ['حي سالم المثال', FakeNationalId::withChecksum()]],
        ['name' => 0, 'id' => 1],
        SheetProfileColumns::savedList(SavedListKind::General),
    );

    expect($rows['rows'])->toHaveCount(1);
});

it('leaves out what a saved list writes before a name', function (string $written) {
    $rows = [1 => [$written]];
    $list = parseSheetRows($rows, ['name' => 0], SheetProfileColumns::savedList(SavedListKind::Martyrs));

    expect($list['rows'][0]->name)->toBe('سامر خالد التجريبي')
        ->and($list['rows'][0]->key)->toBe('سامر خالد التجريبي')
        ->and(parseSheetRows($rows, ['name' => 0])['rows'][0]->name)->toBe($written);
})->with([
    'الشهيد سامر خالد التجريبي', 'الشهيد القائد/ سامر خالد التجريبي', 'الشهيد بإذن الله: سامر خالد التجريبي',
    'ش/ سامر خالد التجريبي', 'الأخ سامر خالد التجريبي',
    'الشهيد/سامر خالد التجريبي', 'الأخ/سامر خالد التجريبي', 'الشهيد/ة سامر خالد التجريبي', 'الأخ/ت: سامر خالد التجريبي',
    'الشهيد:- سامر خالد التجريبي', 'الشهيد بإذن الله تعالى سامر خالد التجريبي', 'الأسير المحرر سامر خالد التجريبي',
    'القائد الميداني سامر خالد التجريبي', 'الشهيد الطفل سامر خالد التجريبي', 'المغفور له سامر خالد التجريبي',
    'الفقيد سامر خالد التجريبي', 'المناضل سامر خالد التجريبي', 'السيد/ سامر خالد التجريبي',
    '1- الشهيد سامر خالد التجريبي', '(1) سامر خالد التجريبي', '3 سامر خالد التجريبي', '1/ سامر خالد التجريبي',
    'الطفل الشهيد سامر خالد التجريبي', 'الطفلة سامر خالد التجريبي', 'السيد/ة سامر خالد التجريبي',
    'شهيد/ة سامر خالد التجريبي', 'الشهيد / ة سامر خالد التجريبي',
]);

it('keeps every letter of the name behind a form of address', function (string $written, string $name) {
    $list = parseSheetRows([1 => [$written]], ['name' => 0], SheetProfileColumns::savedList(SavedListKind::Martyrs));

    expect($list['rows'][0]->name)->toBe($name);
})->with([
    ['الشهيد/هدى سالم المثال', 'هدى سالم المثال'],
    ['الشهيد هدى سالم المثال', 'هدى سالم المثال'],
    ['الأخ/تامر خالد النموذج', 'تامر خالد النموذج'],
]);

it('leaves the names of a saved list as they are written otherwise', function (string $name) {
    $list = parseSheetRows([1 => [$name]], ['name' => 0], SheetProfileColumns::savedList(SavedListKind::Martyrs));

    expect($list['rows'][0]->name)->toBe($name);
})->with([
    'الشهيد', 'سامر خالد الشهيد', 'شادي سالم المثال', 'السيد نادر المثال التجريبي', 'سامر خالد التجريبي رحمه الله',
    'السيد نادر سالم المثال', 'شهيد سالم المثال',
]);
