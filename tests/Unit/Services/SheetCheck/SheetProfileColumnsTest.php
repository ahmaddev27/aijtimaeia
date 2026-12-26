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
use Tests\Support\FakePhone;

/** @param  array<int, list<mixed>>  $rows */
function detectListColumns(array $rows, SavedListKind $kind = SavedListKind::Martyrs): SheetColumns
{
    $width = max(array_map(count(...), $rows));

    return app(SheetColumnDetector::class)->detect(new RawSheet($rows, $width), [], SheetProfileColumns::savedList($kind));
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
})->with(['جوال الزوجة', 'جوال ولي الأمر', 'رقم جوال الوالد', 'هاتف العائلة', 'جوال الأهل', 'جوال ذوي الشهيد']);

it('takes the phone of the member himself, however it is headed', function (string $heading) {
    $columns = detectListColumns([
        1 => ['الاسم', $heading],
        2 => ['نادر بسام الطويل', FakePhone::local()],
    ]);

    expect($columns->column('phone'))->toBe(1);
})->with(['الجوال', 'رقم جوال الشهيد', 'جوال الأخ']);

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
