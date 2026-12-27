<?php

use App\Enums\SavedListKind;
use App\Services\Import\CaseStudies\CaseImportLookups;
use App\Services\SheetCheck\RawSheet;
use App\Services\SheetCheck\SheetCellParser;
use App\Services\SheetCheck\SheetColumnDetector;
use App\Services\SheetCheck\SheetColumns;
use App\Services\SheetCheck\SheetNameFinder;
use App\Services\SheetCheck\SheetProfileColumns;
use App\Services\SheetCheck\SheetRowParser;
use App\Support\ArabicNormalizer;
use Mockery\MockInterface;
use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;

/** @param  array<int, list<mixed>>  $rows */
function detectListColumns(array $rows, SavedListKind $kind = SavedListKind::Martyrs): SheetColumns
{
    $width = max(array_map(count(...), $rows));

    return app(SheetColumnDetector::class)->detect(new RawSheet($rows, $width), [], SheetProfileColumns::savedList($kind));
}

/**
 * A header row and four rows below it: what a heading says decides what stands under it.
 *
 * @param  list<string>  $headings
 * @param  array<int, int>  $filled  column => how many of its rows are filled, all of them when it is not named here
 * @return array<int, list<string|null>>
 */
function listSheetRows(array $headings, array $filled = []): array
{
    $names = ['نادر بسام الطويل', 'وليد حمدان السنديان', 'سامر خالد التجريبي', 'رامي فادي الليموني'];
    $rows = [1 => $headings];
    foreach (range(0, 3) as $row) {
        $rows[] = array_map(fn (string $heading, int $column): ?string => match (true) {
            $row >= ($filled[$column] ?? 4) => null,
            str_contains($heading, 'اسم') => $names[($row + $column) % 4],
            str_contains($heading, 'هوية') => FakeNationalId::withChecksum(),
            default => FakePhone::local(),
        }, $headings, array_keys($headings));
    }

    return $rows;
}

it('gives a list its own roles and leaves those of the sheet check as they were', function () {
    expect(SheetProfileColumns::payments()->roles())->toBe(SheetColumns::ROLES)
        ->and(SheetProfileColumns::savedList(SavedListKind::General)->roles())
        ->toBe(['name', 'id', 'governorate', 'phone', 'task', 'date']);
});

it('takes only the date of martyrdom for a list of martyrs', function () {
    $rows = [
        1 => ['الاسم', 'تاريخ الالتحاق', 'المبلغ'],
        2 => ['نادر بسام الطويل', '01-03-2020', 100],
    ];

    expect(detectListColumns($rows)->date)->toBeNull()
        ->and(detectListColumns($rows)->amount)->toBeNull()
        ->and(detectListColumns($rows, SavedListKind::General)->date)->toBe(1);

    $rows[1][2] = 'تاريخ الاستشهاد';

    expect(detectListColumns($rows)->date)->toBe(2);
});

it('takes the date of martyrdom, never its place, cause or age', function (array $headings, ?int $expected) {
    $columns = detectListColumns([
        1 => ['الاسم', ...$headings],
        2 => ['نادر بسام الطويل', ...array_fill(0, count($headings), '01-03-2024')],
    ]);

    expect($columns->date)->toBe($expected);
})->with([
    'the place before the date' => [['مكان الاستشهاد', 'تاريخ الاستشهاد'], 2],
    'the cause before the date' => [['سبب الاستشهاد', 'تاريخ الاستشهاد'], 2],
    'the place after the date' => [['تاريخ الاستشهاد', 'مكان الاستشهاد'], 1],
    'a date heading before a nearer bare one' => [['الاستشهاد', 'تاريخ الاستشهاد'], 2],
    'the word alone' => [['الاستشهاد'], 1],
    'a date and a place in one' => [['تاريخ ومكان الاستشهاد'], 1],
    'a place and a date in one' => [['مكان وتاريخ الاستشهاد'], 1],
    'the other word for it' => [['مكان الارتقاء', 'تاريخ الارتقاء'], 2],
    'the place alone' => [['مكان الاستشهاد'], null],
    'the cause alone' => [['سبب الاستشهاد'], null],
    'the age alone' => [['العمر عند الاستشهاد'], null],
    'the way it happened' => [['طريقة الاستشهاد'], null],
    'how it happened' => [['كيفية الاستشهاد'], null],
    'its circumstances' => [['ظروف الاستشهاد'], null],
    'the day after the way' => [['طريقة الاستشهاد', 'يوم الاستشهاد'], 2],
    'the year alone' => [['سنة الاستشهاد'], 1],
]);

it('never takes a date of birth as the date of a general list', function () {
    $columns = detectListColumns([
        1 => ['الاسم', 'تاريخ الميلاد'],
        2 => ['نادر بسام الطويل', '01-03-1990'],
    ], SavedListKind::General);

    expect($columns->date)->toBeNull();
});

it('keeps a column that few rows fill', function () {
    $rows = [1 => ['الاسم', 'تاريخ الاستشهاد', 'المهمة']];
    foreach (range(2, 11) as $number) {
        $rows[$number] = ['نادر بسام الطويل', $number < 5 ? '01-03-2024' : null, $number === 11 ? 'حارس' : null];
    }

    $columns = detectListColumns($rows);

    expect($columns->date)->toBe(1)
        ->and($columns->column('task'))->toBe(2)
        ->and($columns->chosen())->toBe([
            'name' => 0, 'id' => null, 'governorate' => null, 'amount' => null, 'currency' => null, 'date' => 1,
            'phone' => null, 'task' => 2,
        ]);
});

it('skips the phone of somebody else', function (string $heading) {
    $rows = [
        1 => ['الاسم', $heading, 'رقم الجوال'],
        2 => ['نادر بسام الطويل', FakePhone::local(), FakePhone::local()],
    ];

    expect(detectListColumns($rows)->column('phone'))->toBe(2);

    $rows[1][2] = 'ملاحظات';

    expect(detectListColumns($rows)->column('phone'))->toBeNull();
})->with([
    'جوال الزوجة', 'جوال ولي الأمر', 'رقم جوال الوالد', 'هاتف العائلة', 'جوال الأهل', 'جوال ذوي الشهيد', 'جوال الأرملة',
    'جوال الأسرة', 'جوال زوجته', 'جوال شقيق الشهيد', 'جوال الأخت', 'جوال أبو الشهيد', 'جوال الجار',
]);

it('takes the phone of the member himself, however it is headed', function (string $heading) {
    $columns = detectListColumns([
        1 => ['الاسم', $heading],
        2 => ['نادر بسام الطويل', FakePhone::local()],
    ]);

    expect($columns->column('phone'))->toBe(1);
})->with(['الجوال', 'رقم جوال الشهيد', 'جوال الأخ', 'رقم الجوال (واتساب)', 'جوال 1', 'رقم الجوال الأساسي']);

it('takes the phone of a beneficiary in a general list only, where he is the one listed', function () {
    $rows = listSheetRows(['الاسم', 'جوال المستفيد']);

    expect(detectListColumns($rows, SavedListKind::General)->column('phone'))->toBe(1)
        ->and(detectListColumns($rows)->column('phone'))->toBeNull();
});

it('reads the name, the ID and the phone of the martyr and not of somebody beside him', function (array $headings, array $filled, array $expected) {
    $columns = detectListColumns(listSheetRows($headings, $filled));

    expect([$columns->name, $columns->id, $columns->column('phone')])->toBe($expected);
})->with([
    'a guardian whose columns are fuller' => [['اسم الشهيد', 'رقم الهوية', 'اسم ولي الأمر', 'هوية ولي الأمر'], [0 => 1, 1 => 1], [0, 1, null]],
    'two plain ID columns' => [['اسم الشهيد', 'رقم الهوية', 'اسم ولي الأمر', 'رقم الهوية'], [1 => 1], [0, 1, null]],
    'the only ID behind the guardian' => [['اسم الشهيد', 'اسم ولي الأمر', 'رقم الهوية', 'رقم الجوال'], [], [0, null, null]],
    'his own ID column left empty' => [['الاسم', 'رقم الهوية', 'اسم الزوجة', 'رقم الهوية'], [1 => 0], [0, null, null]],
    'his ID before his name' => [['رقم الهوية', 'اسم الشهيد', 'اسم ولي الأمر', 'رقم الهوية'], [0 => 1], [1, 0, null]],
    'two blocks with the same headings' => [['الاسم', 'رقم الهوية', 'الاسم', 'رقم الهوية', 'رقم الجوال'], [0 => 3, 1 => 1], [0, 1, null]],
    'the recipient first' => [['الاسم', 'رقم الهوية', 'رقم الجوال', 'اسم الشهيد'], [], [3, null, null]],
    'a beneficiary before the martyr' => [['اسم المستفيد', 'رقم الهوية', 'اسم الشهيد', 'هوية الشهيد'], [2 => 3, 3 => 1], [2, 3, null]],
    'a row for each child' => [['اسم الشهيد', 'هوية الشهيد', 'اسم الطفل', 'هوية الطفل'], [0 => 1, 1 => 1], [0, 1, null]],
    'a phone behind the widow' => [['اسم الشهيد', 'رقم الهوية', 'اسم الأرملة', 'رقم الجوال'], [], [0, 1, null]],
    'his phone behind the widow' => [['اسم الشهيد', 'رقم الهوية', 'اسم الأرملة', 'جوال الشهيد'], [], [0, 1, 3]],
    'the name of his mother' => [['اسم الشهيد', 'اسم الأم', 'رقم الهوية', 'رقم الجوال'], [], [0, 2, 3]],
    'a name as the ID writes it' => [['الاسم حسب الهوية', 'رقم الهوية'], [], [0, 1, null]],
]);

it('lets the name heading of a general list tell whom it is about', function (array $headings, array $filled, array $expected) {
    $columns = detectListColumns(listSheetRows($headings, $filled), SavedListKind::General);

    expect([$columns->name, $columns->id, $columns->column('phone')])->toBe($expected);
})->with([
    'widows' => [['اسم الأرملة', 'هوية الأرملة', 'جوال الأرملة', 'اسم الشهيد', 'هوية الشهيد'], [1 => 1], [0, 1, 2]],
    'orphans with a fuller guardian' => [['اسم اليتيم', 'رقم الهوية', 'اسم ولي الأمر', 'رقم الهوية', 'رقم الجوال'], [0 => 3, 1 => 1], [0, 1, 4]],
    'members with their wives' => [['الاسم', 'رقم الهوية', 'اسم الزوجة', 'هوية الزوجة', 'رقم الجوال'], [], [0, 1, 4]],
]);

it('knows a guardian who stands beside several names', function () {
    $rows = [1 => ['اسم الشهيد', 'اسم ولي الأمر', 'رقم الهوية']];
    foreach (['نادر بسام الطويل', 'وليد بسام الطويل', 'رامي بسام الطويل'] as $name) {
        $rows[] = [$name, 'بسام سالم الطويل', FakeNationalId::withChecksum()];
    }

    expect(detectListColumns($rows)->id)->toBeNull();
});

it('takes the first name and the ID beside it when nothing heads the columns', function () {
    $rows = listSheetRows(['الاسم', 'رقم الهوية', 'الاسم', 'رقم الهوية']);
    unset($rows[1]);

    $columns = detectListColumns($rows);

    expect([$columns->headerRow, $columns->name, $columns->id])->toBe([null, 0, 1]);
});

it('finds a header row that names the martyr without saying «اسم»', function () {
    $columns = detectListColumns([
        1 => ['كشف تجريبي'],
        2 => ['الشهيد', 'تاريخ الاستشهاد'],
        3 => ['نادر بسام الطويل', '01-03-2024'],
    ]);

    expect([$columns->headerRow, $columns->name, $columns->date])->toBe([2, 0, 1]);
});

it('does not take a column of yes and no for the name because it says «شهيد»', function () {
    $columns = detectListColumns([
        1 => ['شهيد', 'الاسم', 'رقم الهوية'],
        2 => ['نعم', 'نادر بسام الطويل', FakeNationalId::withChecksum()],
        3 => ['لا', 'سامر خالد التجريبي', FakeNationalId::withChecksum()],
    ]);

    expect([$columns->name, $columns->id])->toBe([1, 2]);
});

it('leaves the sheet check with its own order: there the fuller ID column wins', function () {
    $rows = listSheetRows(['الاسم', 'رقم الهوية', 'اسم ولي الأمر', 'رقم الهوية'], [1 => 1]);

    $columns = app(SheetColumnDetector::class)->detect(new RawSheet($rows, 4));

    expect([$columns->name, $columns->id])->toBe([0, 3]);
});

it('reads the date of a list', function (mixed $cell, ?string $expected) {
    expect(app(SheetCellParser::class)->listDate($cell))->toBe($expected);
})->with([
    'year first' => ['2024-05-01', '2024-05-01'],
    'slashes' => ['2024/5/1', '2024-05-01'],
    'dots' => ['2024.05.01', '2024-05-01'],
    'day first' => ['01-05-2024', '2024-05-01'],
    'a date cell' => [new DateTimeImmutable('2024-05-01'), '2024-05-01'],
    'the first day taken' => ['1948-01-01', '1948-01-01'],
    'before it' => ['1947-12-31', null],
    'the future' => ['2030-01-01', null],
    'a bare year' => [2024, null],
    'no such month' => ['2024-13-01', null],
    'words' => ['غير معروف', null],
    'empty' => [null, null],
]);

it('keeps the raw cells of a list and a short row that only has a phone', function () {
    $this->mock(CaseImportLookups::class, function (MockInterface $lookups) {
        $lookups->shouldReceive('resolve')->andReturn(['governorate_id' => null, 'sector_id' => null, 'region_id' => null, 'errors' => []]);
    });
    $phone = FakePhone::local();
    $sheet = new RawSheet([
        1 => ['م', 'الاسم', 'الجوال', 'المهمة', 'تاريخ الاستشهاد', 'المحافظة'],
        2 => [1, 'نادر بسام الطويل', null, 'حارس', 2024, 'محافظة السهل'],
        3 => [null, 'وليد حمدان', $phone, null, null, null],
    ], 6);
    $profile = SheetProfileColumns::savedList(SavedListKind::Martyrs);
    $columns = app(SheetColumnDetector::class)->detect($sheet, [], $profile);

    [$first, $second] = app(SheetRowParser::class)->parse($sheet, $columns, $profile)['rows'];

    expect($first->date)->toBeNull()
        ->and($first->dateText)->toBe('2024')
        ->and($first->taskText)->toBe('حارس')
        ->and($first->governorateText)->toBe('محافظة السهل')
        ->and($second->phoneText)->toBe($phone);
});

it('also looks for near names of a name somebody has exactly when asked', function () {
    $key = ArabicNormalizer::forSearch('محمد احمد سالم النجار');
    $names = ['p:1' => $key, 'p:2' => ArabicNormalizer::forSearch('محمد احمد سالم علي النجار')];
    $finder = app(SheetNameFinder::class);

    expect($finder->find([$key], $names, [], [])->refs()[$key])->toBe(['p:1'])
        ->and($finder->find([$key], $names, [], [], true)->refs()[$key])->toBe(['p:1', 'p:2']);
});
