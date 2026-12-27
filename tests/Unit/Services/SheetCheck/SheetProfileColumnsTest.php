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
    $places = ['حي السهل الشرقي', 'حي الجبل الغربي', 'شارع المثال الأول', 'قرية النموذج الجديدة'];
    // These head a column of names without saying «اسم».
    $unnamed = [
        'الطالب', 'مقدم الطلب', 'ولي الأمر', 'ولي الأمر حسب الهوية', 'الشهيد', 'الأطفال', 'رب الأسرة', 'المستفيد/ة', 'المستفيدة',
        'المستفيدين', 'مستلم المساعدة', 'حاضنة الأيتام', 'المسؤول المباشر', 'مسؤول المربع', 'المتابع', 'جهة الاتصال',
    ];
    $rows = [1 => $headings];
    foreach (range(0, 3) as $row) {
        $rows[] = array_map(fn (string $heading, int $column): ?string => match (true) {
            $row >= ($filled[$column] ?? 4) => null,
            str_contains($heading, 'اسم'), str_contains($heading, 'أسماء'),
            in_array($heading, $unnamed, true) => $names[($row + $column) % 4],
            str_contains($heading, 'هوية') => FakeNationalId::withChecksum(),
            str_contains($heading, 'تاريخ') => '0'.($row + 1).'-03-2024',
            $heading === 'العنوان', $heading === 'مكان النزوح' => $places[$row],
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
    'a beneficiary behind the martyr' => [['اسم الشهيد/ة', 'رقم الهوية', 'اسم المستفيد', 'رقم الهوية', 'رقم الجوال'], [], [0, 1, null]],
    'the applicant first' => [['اسم مقدم الطلب', 'رقم الهوية', 'رقم الجوال', 'اسم الشهيد/ة'], [], [3, null, null]],
    'an applicant headed without «اسم»' => [['اسم الشهيد', 'مقدم الطلب', 'رقم الهوية', 'رقم الجوال'], [], [0, null, null]],
    'the names of the family' => [['اسم الشهيد', 'أسماء أفراد الأسرة', 'رقم الهوية'], [], [0, null, null]],
    'the mother of the martyr first' => [['اسم أم الشهيد', 'رقم الهوية', 'رقم الجوال', 'اسم الشهيد'], [], [3, null, null]],
    'an ID for him and for his mother' => [['اسم الشهيد', 'رقم الهوية', 'اسم الأم', 'رقم الهوية', 'رقم الجوال'], [], [0, 1, null]],
    'his own ID left empty before that of his mother' => [['اسم الشهيد', 'رقم الهوية', 'اسم الأم', 'رقم الهوية', 'رقم الجوال'], [1 => 0], [0, null, null]],
    'his father' => [['اسم الشهيد', 'اسم والده', 'رقم الهوية', 'رقم الجوال'], [], [0, null, null]],
    'a guardian as the ID writes him' => [['اسم الشهيد', 'اسم ولي الأمر حسب الهوية', 'رقم الهوية', 'رقم الجوال'], [], [0, null, null]],
    'the plural heading' => [['الأسماء', 'رقم الهوية', 'اسم المستفيد', 'رقم الجوال'], [], [0, 1, null]],
    'the ID and phone of the applicant' => [['اسم الشهيد', 'هوية مقدم الطلب', 'جوال مقدم الطلب'], [], [0, null, null]],
    'his war name' => [['اسم الشهيد', 'الاسم الحركي', 'رقم الهوية', 'رقم الجوال'], [], [0, 2, 3]],
    'a contact number' => [['اسم الشهيد', 'رقم الهوية', 'رقم التواصل'], [], [0, 1, 2]],
    'a sparse first block' => [['الاسم', 'رقم الهوية', 'اسم الطفل', 'هوية الطفل'], [0 => 1, 1 => 1], [0, 1, null]],
    'a guardian without a name' => [['اسم الشهيد', 'تاريخ الاستشهاد', 'اسم ولي الأمر', 'رقم الهوية', 'رقم الجوال'], [2 => 0], [0, null, null]],
    'a guardian headed without «اسم», as the ID writes him' => [['اسم الشهيد', 'ولي الأمر حسب الهوية', 'رقم الهوية', 'رقم الجوال'], [], [0, null, null]],
    'a contact behind his ID' => [['اسم الشهيد', 'رقم الهوية', 'اسم جهة الاتصال', 'رقم الجوال'], [], [0, 1, null]],
    'a martyred father before an orphan' => [['اسم الأب الشهيد', 'تاريخ الاستشهاد', 'اسم اليتيم', 'رقم الهوية', 'رقم الجوال'], [], [0, null, null]],
    'a martyred husband before an orphan' => [['اسم الزوج الشهيد', 'تاريخ الاستشهاد', 'اسم اليتيم', 'رقم الهوية', 'رقم الجوال'], [], [0, null, null]],
    'a martyred mother before an orphan' => [['اسم الأم الشهيدة', 'تاريخ الاستشهاد', 'اسم اليتيم', 'رقم الهوية', 'رقم الجوال'], [], [0, null, null]],
    'his ID first, that of his mother behind her' => [['رقم الهوية', 'اسم الشهيد', 'اسم الأم', 'رقم الهوية', 'رقم الجوال'], [], [1, 0, null]],
    'his ID first and empty' => [['رقم الهوية', 'اسم الشهيد', 'اسم الأم', 'رقم الهوية', 'رقم الجوال'], [0 => 0], [1, null, null]],
    'an ID headed as that of the beneficiary' => [['اسم الشهيد', 'تاريخ الاستشهاد', 'رقم الهوية (المستفيد)', 'رقم الجوال (المستفيد)'], [], [0, null, null]],
    'an ID headed as that of the orphan' => [['اسم الشهيد', 'تاريخ الاستشهاد', 'الهوية (اليتيم)', 'رقم الجوال (المستفيد)'], [], [0, null, null]],
]);

it('takes the name of the martyr, whatever its heading adds', function (string $heading) {
    $columns = detectListColumns(listSheetRows([$heading, 'رقم الهوية', 'تاريخ الاستشهاد', 'اسم المستفيد', 'رقم الهوية', 'رقم الجوال']));

    expect([$columns->name, $columns->id, $columns->column('phone')])->toBe([0, 1, null]);
})->with(['اسم الشهيد كما في الهوية', 'اسم الشهيد (مطلوب)', 'اسم الشهيد مع اللقب', 'اسم الشهيد / الاسم الحركي']);

it('leaves the column of another name he goes by for the one with his own', function (string $heading) {
    $columns = detectListColumns(listSheetRows([$heading, 'الاسم الرباعي', 'رقم الهوية', 'رقم الجوال']));

    expect([$columns->name, $columns->id, $columns->column('phone')])->toBe([1, 2, 3]);
})->with(['اسم الشهيد الحركي', 'اسم الشهيد بالإنجليزية', 'اسم الشهيد باللغة الإنجليزية', 'الاسم الحركي']);

it('takes neither the ID nor the phone behind somebody beside the martyr', function (string $heading) {
    $columns = detectListColumns(listSheetRows(['اسم الشهيد', 'تاريخ الاستشهاد', $heading, 'رقم الهوية', 'رقم الجوال']));

    expect([$columns->name, $columns->id, $columns->column('phone')])->toBe([0, null, null]);
})->with(['مستلم المساعدة', 'المستفيد/ة', 'حاضنة الأيتام', 'المسؤول المباشر', 'المتابع', 'رب الأسرة', 'اسم جهة الاتصال']);

it('knows somebody beside the martyr however the cells are written', function (array $headings, int $column, array $cells, array $expected) {
    $rows = listSheetRows($headings);
    foreach ($cells as $at => $cell) {
        $rows[$at + 2][$column] = $cell;
    }

    $columns = detectListColumns($rows);

    expect([$columns->name, $columns->id, $columns->column('phone')])->toBe($expected);
})->with([
    'the first name of a clerk' => [['اسم الشهيد', 'رقم الهوية', 'اسم الباحث', 'رقم الجوال'], 2, ['سامر', 'سامر', 'هدى', 'سامر'], [0, 1, null]],
    'the first names of children' => [['اسم الشهيد', 'تاريخ الاستشهاد', 'اسم الطفل', 'رقم الهوية'], 2, ['سالم', 'هدى', 'رامي', 'منى'], [0, null, null]],
    'who he is behind the name' => [['اسم الشهيد', 'تاريخ الاستشهاد', 'اسم المستفيد', 'رقم الهوية', 'رقم الجوال'], 2, array_fill(0, 4, 'سالم وليد المثال / والده'), [0, null, null]],
    'dashes where there is nobody' => [['اسم الشهيد', 'تاريخ الاستشهاد', 'اسم ولي الأمر', 'رقم الهوية', 'رقم الجوال'], 2, ['-', '-', '-', 'هدى سالم المثال'], [0, null, null]],
    'a martyr with a sign in his name' => [['اسم الشهيد', 'رقم الهوية', 'اسم المستفيد', 'رقم الهوية', 'رقم الجوال'], 0, array_fill(0, 4, 'نادر بسام الطويل "أبو خالد"'), [0, 1, null]],
]);

it('lets the name heading of a general list tell whom it is about', function (array $headings, array $filled, array $expected) {
    $columns = detectListColumns(listSheetRows($headings, $filled), SavedListKind::General);

    expect([$columns->name, $columns->id, $columns->column('phone')])->toBe($expected);
})->with([
    'widows' => [['اسم الأرملة', 'هوية الأرملة', 'جوال الأرملة', 'اسم الشهيد', 'هوية الشهيد'], [1 => 1], [0, 1, 2]],
    'orphans with a fuller guardian' => [['اسم اليتيم', 'رقم الهوية', 'اسم ولي الأمر', 'رقم الهوية', 'رقم الجوال'], [0 => 3, 1 => 1], [0, 1, 4]],
    'members with their wives' => [['الاسم', 'رقم الهوية', 'اسم الزوجة', 'هوية الزوجة', 'رقم الجوال'], [], [0, 1, 4]],
    'a student behind his guardian' => [['اسم ولي الأمر', 'رقم الهوية', 'رقم الجوال', 'اسم الطالب', 'رقم الهوية'], [], [3, 4, 2]],
    'a student headed without «اسم»' => [['الطالب', 'رقم الهوية', 'اسم ولي الأمر', 'رقم الجوال'], [], [0, 1, 3]],
    'a project and its owner' => [['اسم المشروع', 'اسم صاحب المشروع', 'رقم الهوية', 'رقم الجوال'], [], [1, 2, 3]],
    'husbands with their wives' => [['اسم الزوج رباعي', 'رقم هوية الزوج', 'اسم الزوجة رباعي', 'رقم هوية الزوجة', 'رقم الجوال', 'مكان النزوح'], [], [0, 1, 4]],
    'recipients alone' => [['اسم المستلم', 'رقم الهوية', 'رقم الجوال', 'العنوان'], [], [0, 1, 2]],
    'a delegate before the beneficiary' => [['اسم المندوب', 'رقم الجوال', 'اسم المستفيد', 'رقم الهوية', 'جوال المستفيد'], [], [2, 3, 4]],
    'the phone behind a delegate' => [['اسم المستفيد', 'رقم الهوية', 'اسم المندوب', 'رقم الجوال'], [], [0, 1, null]],
    'the phone of an employee' => [['اسم المستفيد', 'رقم الهوية', 'اسم الموظف', 'جوال الموظف'], [], [0, 1, null]],
    'a bare name before an employee' => [['الاسم', 'رقم الهوية', 'اسم الموظف', 'جوال الموظف'], [], [0, 1, null]],
    'widows of martyrs' => [['اسم أرملة الشهيد', 'رقم الهوية', 'رقم الجوال', 'اسم الشهيد', 'هوية الشهيد'], [], [0, 1, 2]],
    'a widow with her own headings' => [['اسم أرملة الشهيد', 'رقم هوية الأرملة', 'جوال الأرملة'], [], [0, 1, 2]],
    'a child and his custodian' => [['اسم الطفل', 'هوية الحاضنة', 'جوال الحاضنة'], [], [0, null, null]],
    'a mother before her child' => [['اسم الأم', 'رقم الهوية', 'رقم الجوال', 'اسم الطفل'], [], [3, null, 2]],
    'a mother before the names of her children' => [['اسم الأم', 'رقم الهوية', 'أسماء الأطفال', 'رقم الجوال'], [], [0, 1, 3]],
    'a father before his children' => [['رب الأسرة', 'رقم الهوية', 'الأطفال', 'رقم الجوال'], [], [0, 1, 3]],
    'a child whose ID may be missing' => [['اسم الطفل', 'رقم الهوية (إن وجد)', 'اسم الأم', 'رقم الهوية', 'رقم الجوال'], [], [0, 1, 4]],
    'widows behind their husbands' => [['اسم الزوج', 'اسم الأرملة', 'رقم هوية الأرملة', 'جوال الأرملة'], [], [1, 2, 3]],
    'widows behind their late husbands' => [['اسم الزوج المتوفى', 'اسم الأرملة', 'رقم الهوية', 'رقم الجوال'], [], [1, 2, 3]],
    'a beneficiary before her martyr' => [['المستفيدة', 'رقم الهوية', 'الشهيد', 'رقم الجوال'], [], [0, 1, 3]],
    'a delegate before a beneficiary of either kind' => [['اسم المندوب', 'المستفيد/ة', 'رقم الهوية', 'رقم الجوال'], [], [1, 2, 3]],
    'a delegate before the beneficiaries' => [['اسم المندوب', 'المستفيدين', 'رقم الهوية', 'رقم الجوال'], [], [1, 2, 3]],
    'a delegate before the head of a family' => [['اسم المندوب', 'رب الأسرة', 'رقم الهوية', 'رقم الجوال'], [], [1, 2, 3]],
    'an official before everybody' => [['مسؤول المربع', 'رقم الجوال', 'الاسم', 'رقم الهوية', 'رقم الجوال'], [], [2, 3, 4]],
    'an establishment and its owner' => [['اسم المنشأة', 'اسم صاحب المنشأة', 'رقم الهوية', 'رقم الجوال'], [], [1, 2, 3]],
]);

it('takes no phone behind somebody a general list is not about', function (string $heading) {
    $columns = detectListColumns(listSheetRows(['الاسم', 'رقم الهوية', $heading, 'رقم الجوال']), SavedListKind::General);

    expect([$columns->name, $columns->id, $columns->column('phone')])->toBe([0, 1, null]);
})->with(['اسم مسؤول المخيم', 'اسم المدير', 'اسم الكفيل', 'اسم رئيس اللجنة', 'جهة الاتصال', 'المتابع']);

it('never takes what stands behind somebody who is repeated in every row', function (string $heading, SavedListKind $kind) {
    $rows = listSheetRows(['الاسم', $heading, 'رقم الهوية', 'رقم الجوال']);
    foreach (range(2, 5) as $number) {
        $rows[$number][1] = 'هدى سالم المثال';
    }

    $columns = detectListColumns($rows, $kind);

    expect([$columns->name, $columns->id, $columns->column('phone')])->toBe([0, null, null]);
})->with([
    'a clerk of a martyrs list' => ['اسم الموظف', SavedListKind::Martyrs],
    'a father in a martyrs list' => ['اسم والده', SavedListKind::Martyrs],
    'a recipient of a martyrs list' => ['اسم المستلم', SavedListKind::Martyrs],
    'a clerk of a general list' => ['اسم الموظف', SavedListKind::General],
    'a recipient of a general list' => ['اسم المستلم', SavedListKind::General],
]);

it('reads names written with an address before them', function () {
    $columns = detectListColumns([
        1 => ['رقم الهوية', 'اسم الشهيد'],
        2 => [FakeNationalId::withChecksum(), 'الشهيد/ سامر خالد التجريبي'],
        3 => [FakeNationalId::withChecksum(), 'الشهيد/ نادر بسام الطويل'],
    ]);

    expect([$columns->name, $columns->id])->toBe([1, 0]);
});

it('never takes «تاريخ الولادة» as the date of a list', function (SavedListKind $kind) {
    $columns = detectListColumns(listSheetRows(['الاسم', 'تاريخ الولادة']), $kind);

    expect($columns->date)->toBeNull();
})->with([
    'a general list' => [SavedListKind::General],
    'a martyrs list' => [SavedListKind::Martyrs],
]);

it('takes the short «ت. الاستشهاد» as the date of a martyrs list', function () {
    $columns = detectListColumns([
        1 => ['الاسم', 'ت. الاستشهاد'],
        2 => ['نادر بسام الطويل', '01-03-2024'],
    ]);

    expect($columns->date)->toBe(1);
});

it('takes the row that heads the names, not a form line or a signature block', function (
    array $rows,
    SavedListKind $kind,
    array $expected,
) {
    $rows = array_map(fn (array $cells): array => array_map(fn (mixed $cell): mixed => match ($cell) {
        '<id>' => FakeNationalId::withChecksum(),
        '<phone>' => FakePhone::local(),
        default => $cell,
    }, $cells), $rows);

    $columns = detectListColumns($rows, $kind);

    expect([$columns->headerRow, $columns->name, $columns->id])->toBe($expected);
})->with([
    'form labels above a martyrs table' => [
        [
            1 => ['المحافظة:', 'السهل', null, 'التاريخ:', '01-03-2024'],
            2 => ['م', 'اسم الشهيد', 'تاريخ الاستشهاد', 'اسم ولي الأمر', 'هوية ولي الأمر'],
            3 => [1, 'نادر بسام الطويل', '01-03-2024', 'هدى سالم المثال', '<id>'],
            4 => [2, 'سامر خالد التجريبي', '02-03-2024', 'ليلى ماهر العينة', '<id>'],
        ],
        SavedListKind::Martyrs,
        [2, 1, null],
    ],
    'form labels above a general table' => [
        [
            1 => ['الرقم:', '125', null, 'التاريخ:', '01-03-2024'],
            2 => ['م', 'اسم الطالب', 'الصف', 'اسم ولي الأمر', 'هوية ولي الأمر'],
            3 => [1, 'نادر بسام الطويل', 'الأول', 'هدى سالم المثال', '<id>'],
            4 => [2, 'سامر خالد التجريبي', 'الثاني', 'ليلى ماهر العينة', '<id>'],
        ],
        SavedListKind::General,
        [2, 1, null],
    ],
    'a status that says «شهيد»' => [
        [
            1 => ['اسم الشهيد', 'الحالة', 'السكن'],
            2 => ['نادر بسام الطويل', 'شهيد', 'محافظة السهل'],
            3 => ['سامر خالد التجريبي', 'شهيد', 'محافظة السهل'],
        ],
        SavedListKind::Martyrs,
        [1, 0, null],
    ],
    'the same rows without a header' => [
        [
            1 => ['نادر بسام الطويل', 'شهيد', 'محافظة السهل'],
            2 => ['سامر خالد التجريبي', 'شهيد', 'محافظة السهل'],
        ],
        SavedListKind::Martyrs,
        [null, 0, null],
    ],
    'a column that says what the document is' => [
        [
            1 => ['اسم الشهيد', 'نوع الوثيقة', 'رقم الوثيقة', 'تاريخ الاستشهاد'],
            2 => ['نادر بسام الطويل', 'هوية', '<id>', '01-03-2024'],
            3 => ['سامر خالد التجريبي', 'هوية', '<id>', '02-03-2024'],
        ],
        SavedListKind::Martyrs,
        [1, 0, 2],
    ],
    'a signature block below' => [
        [
            1 => ['اسم الشهيد', 'تاريخ الاستشهاد', 'العنوان'],
            2 => ['نادر بسام الطويل', '01-03-2024', 'حي السهل الشرقي'],
            3 => ['سامر خالد التجريبي', '02-03-2024', 'حي الجبل الغربي'],
            5 => ['الاسم', 'الصفة', 'التوقيع'],
            6 => ['هدى سالم المثال', 'أمين السر', null],
            7 => ['ليلى ماهر العينة', 'أمين الصندوق', null],
        ],
        SavedListKind::Martyrs,
        [1, 0, null],
    ],
    'a title above' => [
        [
            1 => ['أسماء الشهداء'],
            2 => ['م', 'اسم الشهيد', 'رقم الهوية', 'تاريخ الاستشهاد'],
            3 => [1, 'نادر بسام الطويل', '<id>', '01-03-2024'],
            4 => [2, 'سامر خالد التجريبي', '<id>', '02-03-2024'],
        ],
        SavedListKind::Martyrs,
        [2, 1, 2],
    ],
    'the name of the sheet above' => [
        [
            1 => ['اسم الكشف: الدفعة الأولى'],
            2 => ['م', 'اسم الشهيد', 'رقم الهوية', 'تاريخ الاستشهاد'],
            3 => [1, 'نادر بسام الطويل', '<id>', '01-03-2024'],
            4 => [2, 'سامر خالد التجريبي', '<id>', '02-03-2024'],
        ],
        SavedListKind::Martyrs,
        [2, 1, 2],
    ],
    'a form line with a name label above' => [
        [
            1 => ['اسم الجمعية:', 'جمعية المثال', 'التاريخ:', '01-03-2024'],
            2 => ['م', 'اسم الشهيد', 'رقم الهوية', 'تاريخ الاستشهاد'],
            3 => [1, 'نادر بسام الطويل', '<id>', '01-03-2024'],
            4 => [2, 'سامر خالد التجريبي', '<id>', '02-03-2024'],
        ],
        SavedListKind::Martyrs,
        [2, 1, 2],
    ],
    'a form line with label and value in one cell' => [
        [
            1 => ['اسم المشرف: سامر خالد', 'المحافظة: السهل', 'التاريخ: 01-03-2024'],
            2 => [null, 'الاسم', 'رقم الهوية', 'اسم ولي الأمر', 'رقم الجوال'],
            3 => [1, 'نادر بسام الطويل', '<id>', 'هدى سالم المثال', '<phone>'],
            4 => [2, 'رامي فادي الليموني', '<id>', 'ليلى ماهر العينة', '<phone>'],
        ],
        SavedListKind::General,
        [2, 1, 2],
    ],
    'a form line longer than the header' => [
        [
            1 => ['المحافظة: السهل', null, null, null, null, 'اسم المشرف: سامر خالد'],
            2 => ['م', 'الاسم', 'رقم الهوية', 'اسم ولي الأمر', 'رقم الجوال'],
            3 => [1, 'نادر بسام الطويل', '<id>', 'هدى سالم المثال', '<phone>'],
            4 => [2, 'رامي فادي الليموني', '<id>', 'ليلى ماهر العينة', '<phone>'],
        ],
        SavedListKind::General,
        [2, 1, 2],
    ],
    'labels and values in cells of their own' => [
        [
            1 => ['اسم المشرف', 'سامر خالد', 'التاريخ', '01-03-2024'],
            2 => [null, 'الاسم', 'اسم ولي الأمر', 'رقم الهوية'],
            3 => [1, 'نادر بسام الطويل', 'هدى سالم المثال', '<id>'],
            4 => [2, 'رامي فادي الليموني', 'ليلى ماهر العينة', '<id>'],
        ],
        SavedListKind::General,
        [2, 1, null],
    ],
    'a form line above a header without the usual words' => [
        [
            1 => ['اسم المشرف: سامر خالد', 'المحافظة: السهل', 'التاريخ: 01-03-2024'],
            2 => ['م', 'اسم الأرملة', 'هوية الأرملة', 'اسم الشهيد', 'جوال الأرملة'],
            3 => [1, 'هدى سالم المثال', '<id>', 'نادر بسام الطويل', '<phone>'],
            4 => [2, 'ليلى ماهر العينة', '<id>', 'رامي فادي الليموني', '<phone>'],
        ],
        SavedListKind::General,
        [2, 1, 2],
    ],
    'a form line that says «الاسم:»' => [
        [
            1 => ['المحافظة:', 'السهل', 'الاسم:', 'هدى سالم المثال'],
            3 => ['م', 'اسم الشهيد', 'رقم الهوية', 'تاريخ الاستشهاد'],
            4 => [1, 'نادر بسام الطويل', '<id>', '01-03-2024'],
            5 => [2, 'رامي فادي الليموني', '<id>', '02-03-2024'],
        ],
        SavedListKind::Martyrs,
        [3, 1, 2],
    ],
    'headings that end with a colon' => [
        [
            1 => ['الاسم:', 'رقم الهوية:', 'رقم الجوال:'],
            2 => ['نادر بسام الطويل', '<id>', '<phone>'],
            3 => ['رامي فادي الليموني', '<id>', '<phone>'],
        ],
        SavedListKind::Martyrs,
        [1, 0, 1],
    ],
    'a table of contacts above' => [
        [
            1 => ['المحافظة', 'اسم المنسق', 'رقم الجوال'],
            2 => ['السهل', 'سامر خالد التجريبي', '<phone>'],
            4 => ['م', 'الاسم', 'السكن', 'الحالة'],
            5 => [1, 'نادر بسام الطويل', 'حي السهل', 'شهيد'],
            6 => [2, 'رامي فادي الليموني', 'حي الجبل', 'شهيد'],
        ],
        SavedListKind::Martyrs,
        [4, 1, null],
    ],
    'a table of contacts with the usual heading above' => [
        [
            1 => ['الاسم', 'الصفة', 'رقم الجوال'],
            2 => ['سامر خالد التجريبي', 'منسق', '<phone>'],
            4 => ['م', 'اسم الشهيد', 'تاريخ الاستشهاد', 'العنوان'],
            5 => [1, 'نادر بسام الطويل', '01-03-2024', 'حي السهل'],
            6 => [2, 'رامي فادي الليموني', '02-03-2024', 'حي الجبل'],
        ],
        SavedListKind::Martyrs,
        [4, 1, null],
    ],
    'totals above' => [
        [
            1 => ['المحافظة', 'الشهداء', 'الجرحى', 'الأسرى'],
            2 => ['السهل', 25, 100, 30],
            4 => ['م', 'الاسم', 'تاريخ الاستشهاد', 'العنوان'],
            5 => [1, 'نادر بسام الطويل', '01-03-2024', 'حي السهل'],
            6 => [2, 'رامي فادي الليموني', '02-03-2024', 'حي الجبل'],
        ],
        SavedListKind::Martyrs,
        [4, 1, null],
    ],
    'a title in two cells' => [
        [
            1 => ['أسماء الشهداء', null, null, 'محافظة السهل'],
            2 => ['م', 'اسم الشهيد', 'تاريخ الاستشهاد', 'العنوان'],
            3 => [1, 'نادر بسام الطويل', '01-03-2024', 'حي السهل'],
            4 => [2, 'رامي فادي الليموني', '02-03-2024', 'حي الجبل'],
        ],
        SavedListKind::Martyrs,
        [2, 1, null],
    ],
    'a title beside a label' => [
        [
            1 => ['الشهداء', 'المحافظة: السهل'],
            2 => [null, 'اسم الشهيد', 'رقم الهوية', 'تاريخ الاستشهاد', 'رقم الجوال'],
            3 => [1, 'نادر بسام الطويل', '<id>', '01-03-2024', '<phone>'],
            4 => [2, 'رامي فادي الليموني', '<id>', '02-03-2024', '<phone>'],
        ],
        SavedListKind::Martyrs,
        [2, 1, 2],
    ],
    'a first row that reads like a header' => [
        [
            1 => ['اسم الشهيد', 'الفئة', 'السكن'],
            2 => ['نادر بسام الطويل', 'الأطفال', 'محافظة السهل'],
            3 => ['رامي فادي الليموني', 'الرجال', 'محافظة السهل'],
        ],
        SavedListKind::Martyrs,
        [1, 0, null],
    ],
    'a lone «الشهيد» above signatures' => [
        [
            1 => ['الشهيد', 'تاريخ الاستشهاد'],
            2 => ['نادر بسام الطويل', '01-03-2024'],
            3 => ['رامي فادي الليموني', '02-03-2024'],
            5 => ['الاسم', 'الصفة', 'التوقيع'],
            6 => ['هدى سالم المثال', 'أمين السر', null],
        ],
        SavedListKind::Martyrs,
        [1, 0, null],
    ],
    'signatures below a header without the usual words' => [
        [
            1 => ['م', 'اسم الأرملة', 'هوية الأرملة', 'عدد الأبناء', 'مكان النزوح'],
            2 => [1, 'هدى سالم المثال', '<id>', 3, 'حي السهل الشرقي'],
            3 => [2, 'ليلى ماهر العينة', '<id>', 2, 'حي الجبل الغربي'],
            5 => ['الاسم', 'المهمة', 'التوقيع', 'التاريخ'],
            6 => ['سامر خالد التجريبي', 'أمين السر', null, '05-03-2024'],
        ],
        SavedListKind::General,
        [1, 1, 2],
    ],
    'a group of columns with headings of its own' => [
        [
            1 => ['م', 'اسم الشهيد', 'تاريخ الاستشهاد', 'ولي الأمر (الاسم والهوية)', null],
            2 => [null, null, null, 'الاسم', 'رقم الهوية'],
            3 => [1, 'نادر بسام الطويل', '01-03-2024', 'هدى سالم المثال', '<id>'],
            4 => [2, 'رامي فادي الليموني', '02-03-2024', 'ليلى ماهر العينة', '<id>'],
        ],
        SavedListKind::Martyrs,
        [1, 1, null],
    ],
    'the same in a general list' => [
        [
            1 => ['م', 'اسم الأرملة', 'هوية الأرملة', 'بيانات الزوج', null],
            2 => [null, null, null, 'الاسم', 'رقم الهوية'],
            3 => [1, 'هدى سالم المثال', '<id>', 'نادر بسام الطويل', '<id>'],
            4 => [2, 'ليلى ماهر العينة', '<id>', 'رامي فادي الليموني', '<id>'],
        ],
        SavedListKind::General,
        [1, 1, 2],
    ],
]);

it('reads a header of two rows, the upper one naming the martyr', function () {
    $columns = detectListColumns([
        1 => ['م', 'اسم الشهيد', 'تاريخ الاستشهاد', 'بيانات ولي الأمر', null, null],
        2 => [null, null, null, 'الاسم', 'رقم الهوية', 'رقم الجوال'],
        3 => [1, 'نادر بسام الطويل', '01-03-2024', 'هدى سالم المثال', FakeNationalId::withChecksum(), FakePhone::local()],
        4 => [2, 'سامر خالد التجريبي', '02-03-2024', 'ليلى ماهر العينة', FakeNationalId::withChecksum(), FakePhone::local()],
    ]);

    expect([$columns->headerRow, $columns->name, $columns->id, $columns->column('phone'), $columns->date])
        ->toBe([1, 1, null, null, 2]);
});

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
