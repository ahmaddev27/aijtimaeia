<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CouncilsListKit;
use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;
use Tests\Support\ImportFixtures\FakeWorkbookFactory;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['cache.default' => 'array']);
    $this->workbooks = new FakeWorkbookFactory;
});

afterEach(fn () => $this->workbooks->cleanup());

const MARTYR_IMPORT_LIST_A = ['الرقم', 'الاسم الرباعي', 'رقم الهوية', 'رقم الجوال', 'المسمى التنظيمي', '', 'مكان النزوح', 'اسم الوكيل', 'رقم الهوية', 'رقم الجوال', 'صلة القرابة'];
const MARTYR_IMPORT_LIST_B = ['#', 'اسم الشهيد', 'رقم الهوية', 'الصفة التنظيمية', 'تاريخ الاستشهاد', 'الحالة الاجتماعية', 'الحالة', 'اسم وكيل الشهيد', 'صلة القرابة', 'رقم هوية الوكيل', 'رقم جوال الوكيل'];
const MARTYR_IMPORT_LIST_C = ['م', 'اسم الشهيد', 'الهوية', 'المسمى التنظيمي', 'تاريخ الاستشهاد', 'الحالة الاجتماعية', 'اسم الوصي', 'هوية الوصي', 'جوال الوصي', 'قاطع', 'المحافظة'];
const MARTYR_IMPORT_LIST_D = ['#', 'اسم الشهيد', 'رقم هوية الشهيد', 'تاريخ الاستشهاد', 'الحالة الاجتماعية للشهيد', 'الصفة', 'الحالة', 'اسم وكيل', 'هوية الوكيل', 'جوال الوكيل', 'صلة القرابة', 'مكان نزوح الوكيل'];
const MARTYR_IMPORT_LIST_E = ['#', 'الاسم رباعي', 'رقم الهوية', 'رقم الجوال', 'الحالة', 'الصفة التنظيمية', 'اسم الوكيل', 'رقم هوية الوكيل', 'جوال الوكيل', 'صلة القرابة', 'ملاحظات'];

/** The Excel serial of 2024-01-15, as a date cell without a date style reads. */
const MARTYR_IMPORT_EXCEL_DATE = 45306;

/** @param  list<list<mixed>>  $rows */
function martyrImportFile(array $rows): string
{
    return test()->workbooks->write('list-'.bin2hex(random_bytes(4)), ['القائمة' => $rows]);
}

/**
 * @param  array<string, mixed>  $options
 * @return array{0: int, 1: array<string, mixed>, 2: string} exit code, decoded report, printed text
 */
function martyrImportRun(string $path, array $options = []): array
{
    $code = Artisan::call('martyrs:import', ['file' => $path, '--format' => 'json'] + $options);
    $output = Artisan::output();
    $report = json_decode($output, true);

    return [$code, is_array($report) ? $report : [], $output];
}

function martyrImportStored(string $name): object
{
    return DB::table('martyrs')->where('full_name', $name)->sole();
}

/** A list B row with only what the test cares about. */
function martyrImportListBRow(int $serial, string $name, ?string $id, mixed $date = MARTYR_IMPORT_EXCEL_DATE): array
{
    return [$serial, $name, $id === null ? '' : CouncilsListKit::number($id), 'عضو قاطع', $date, 'متزوج', 'شهيد', 'وكيل وهمي', 'أخوه', '', ''];
}

it('reads layout A with two id and phone columns and a date column without a header', function () {
    [$id, $agentId] = [FakeNationalId::withChecksum(), FakeNationalId::withChecksum()];
    [$phone, $agentPhone] = [FakePhone::local(), FakePhone::local()];
    $path = martyrImportFile([MARTYR_IMPORT_LIST_A, [1, 'سامي خالد منير الحداد', CouncilsListKit::number($id), (int) $phone, 'أمين سر شعبة', MARTYR_IMPORT_EXCEL_DATE, 'خيمة قرب الميناء', 'هدى سعيد الحداد', CouncilsListKit::number($agentId), (int) $agentPhone, 'زوجته']]);

    [$code] = martyrImportRun($path);

    expect($code)->toBe(0)
        ->and((array) martyrImportStored('سامي خالد منير الحداد'))->toMatchArray([
            'national_id' => $id, 'rank' => 'section_secretary', 'rank_other' => null, 'martyrdom_date' => '2024-01-15',
            'family_area' => 'خيمة قرب الميناء', 'housing_status' => 'displaced', 'agent_name' => 'هدى سعيد الحداد',
            'agent_national_id' => $agentId, 'agent_phone' => $agentPhone, 'agent_relation' => 'زوجته', 'gender' => 'male',
            'link_status' => 'open', 'import_note' => 'جوال الشهيد: '.$phone,
        ]);
});

it('reads layout B with a text date, a female form and an other title', function () {
    $agentPhone = FakePhone::local();
    $path = martyrImportFile([MARTYR_IMPORT_LIST_B, [1, 'ليلى حسن أحمد النجار', CouncilsListKit::number(FakeNationalId::withChecksum()), 'مسؤولة لجنة', '3/2/2024', 'انسة', 'شهيدة', 'منى حسن النجار', 'أختها', '', (int) $agentPhone]]);

    martyrImportRun($path);

    expect((array) martyrImportStored('ليلى حسن أحمد النجار'))->toMatchArray([
        'rank' => 'other', 'rank_other' => 'مسؤولة لجنة', 'martyrdom_date' => '2024-02-03', 'marital_status' => 'single',
        'gender' => 'female', 'agent_phone' => $agentPhone, 'agent_national_id' => null, 'import_note' => null,
    ]);
});

it('reads layout C with its header in the third row and its governorate column', function () {
    $plain = CouncilsListKit::governorate('محافظة السهل');
    $hill = CouncilsListKit::governorate('محافظة التلة');
    $path = martyrImportFile([
        ['قائمة تجريبية'],
        ['سنة وهمية'],
        MARTYR_IMPORT_LIST_C,
        [1, 'أحمد سالم خليل البرغوثي', CouncilsListKit::number(FakeNationalId::withChecksum()), 'عضو منطقة', MARTYR_IMPORT_EXCEL_DATE, 'أرمل', 'وصي وهمي', '', '', 'قاطع 4', 'السهل'],
        [2, 'محمود ياسر عودة شاهين', CouncilsListKit::number(FakeNationalId::withChecksum()), 'عضو ساحة', MARTYR_IMPORT_EXCEL_DATE, 'مطلق', 'وصي وهمي', '', '', '', 'مكان مجهول'],
    ]);

    [, $report] = martyrImportRun($path, ['--governorate' => $hill->id]);

    expect((array) martyrImportStored('أحمد سالم خليل البرغوثي'))->toMatchArray([
        'governorate_id' => $plain->id, 'marital_status' => 'widowed', 'rank' => 'region_member', 'import_note' => 'قاطع: قاطع 4',
    ])
        ->and((array) martyrImportStored('محمود ياسر عودة شاهين'))->toMatchArray([
            'governorate_id' => $hill->id, 'marital_status' => 'divorced', 'import_note' => 'المحافظة: مكان مجهول',
        ])
        ->and($report['counters']['unknown_governorate'])->toBe(1);
});

it('reads layout D and passes over its trailing empty rows', function () {
    $path = martyrImportFile([
        MARTYR_IMPORT_LIST_D,
        [1, 'خالد منير سامي قاسم', CouncilsListKit::number(FakeNationalId::withChecksum()), '15/01/2024', 'متزوج', 'عضو مجلس تنظيمي', 'أسير سابق', 'وكيل وهمي', '', '', 'ابنها', 'مدرسة الإيواء'],
        ...array_fill(0, 21, array_fill(0, 12, '')),
    ]);

    [, $report] = martyrImportRun($path);

    expect($report['counters'])->toMatchArray(['rows' => 1, 'created' => 1, 'without_name' => 0])
        ->and((array) martyrImportStored('خالد منير سامي قاسم'))->toMatchArray([
            'martyrdom_date' => '2024-01-15', 'rank' => 'council_member', 'gender' => 'female',
            'family_area' => 'مدرسة الإيواء', 'housing_status' => 'displaced', 'import_note' => 'الحالة: أسير سابق',
        ]);
});

it('reads layout E and keeps two agent phones and the notes', function () {
    [$first, $second] = [FakePhone::local(), FakePhone::local()];
    $path = martyrImportFile([MARTYR_IMPORT_LIST_E, [1, 'هدى سعاد رنا حمدان', CouncilsListKit::number(FakeNationalId::withChecksum()), '', 'شهيدة', 'عضو قاطع', 'وكيل وهمي', '', $first.' / '.$second, 'والدها', 'ملف ناقص']]);

    martyrImportRun($path);

    expect((array) martyrImportStored('هدى سعاد رنا حمدان'))->toMatchArray([
        'rank' => 'sector_member', 'agent_phone' => $first, 'agent_phone_alt' => $second, 'gender' => 'female',
        'martyrdom_date' => null, 'import_note' => 'ملاحظات: ملف ناقص',
    ]);
});

it('writes nothing in a dry run and never prints a name, an id or a phone', function () {
    [$id, $agentId, $phone] = [FakeNationalId::withChecksum(), FakeNationalId::withChecksum(false), FakePhone::local()];
    $path = martyrImportFile([MARTYR_IMPORT_LIST_B, [1, 'سامي خالد منير الحداد', CouncilsListKit::number($id), 'عضو قاطع', 'غير معروف', 'متزوج', 'شهيد', 'هدى سعيد الصفدي', 'أخوه', CouncilsListKit::number($agentId), (int) $phone]]);

    [$code, $report, $json] = martyrImportRun($path, ['--dry-run' => true]);
    Artisan::call('martyrs:import', ['file' => $path, '--dry-run' => true]);
    $text = Artisan::output();

    expect($code)->toBe(0)
        ->and(DB::table('martyrs')->count())->toBe(0)
        ->and(Activity::query()->count())->toBe(0)
        ->and($report['dry_run'])->toBeTrue()
        ->and($report['counters'])->toMatchArray(['rows' => 1, 'created' => 1, 'unreadable_date' => 1])
        ->and($report['rows']['unreadable_date'])->toBe(['1']);

    foreach ([$id, $agentId, ltrim($phone, '0'), 'الحداد', 'الصفدي'] as $secret) {
        expect($json)->not->toContain($secret)->and($text)->not->toContain($secret);
    }
});

it('adds nothing on a second run, also for rows without an id, and keeps the stored record', function () {
    $id = FakeNationalId::withChecksum();
    $first = martyrImportFile([MARTYR_IMPORT_LIST_B, martyrImportListBRow(1, 'سامي خالد منير الحداد', $id), martyrImportListBRow(2, 'ليلى حسن أحمد النجار', null)]);
    $changed = martyrImportFile([MARTYR_IMPORT_LIST_B, martyrImportListBRow(1, 'اسم مختلف تماما', $id), martyrImportListBRow(2, 'ليلى حسن احمد النجار', null)]);

    [, $report] = martyrImportRun($first);
    [, $again] = martyrImportRun($changed);

    expect($report['counters'])->toMatchArray(['created' => 2, 'created_without_id' => 1])
        ->and($again['counters'])->toMatchArray(['created' => 0, 'skipped_existing_id' => 1, 'skipped_same_name' => 1])
        ->and(DB::table('martyrs')->count())->toBe(2)
        ->and(martyrImportStored('سامي خالد منير الحداد')->national_id)->toBe($id);
});

it('keeps a wrong check digit and imports a repeated id once', function () {
    $wrong = FakeNationalId::withChecksum(false);
    $path = martyrImportFile([MARTYR_IMPORT_LIST_B, martyrImportListBRow(1, 'سامي خالد منير الحداد', $wrong), martyrImportListBRow(2, 'ليلى حسن أحمد النجار', $wrong)]);

    [, $report] = martyrImportRun($path);

    expect(martyrImportStored('سامي خالد منير الحداد')->national_id)->toBe($wrong)
        ->and($report['counters'])->toMatchArray(['created' => 1, 'bad_check_digit' => 1, 'skipped_repeated_id' => 1])
        ->and($report['rows']['skipped_repeated_id'])->toBe(['2']);
});

it('imports every row whose id is a zero placeholder', function () {
    $path = martyrImportFile([MARTYR_IMPORT_LIST_B, martyrImportListBRow(1, 'سامي خالد منير الحداد', '0'), martyrImportListBRow(2, 'ليلى حسن أحمد النجار', '0')]);

    [, $report] = martyrImportRun($path);

    expect($report['counters'])->toMatchArray(['created' => 2, 'unreadable_id' => 2])
        ->and(DB::table('martyrs')->whereNull('national_id')->count())->toBe(2);
});

it('keeps only the serials up to the limit', function () {
    $path = martyrImportFile([MARTYR_IMPORT_LIST_B, ...array_map(
        fn (int $serial): array => martyrImportListBRow($serial, FakeWorkbookFactory::fakeName($serial), FakeNationalId::withChecksum()),
        [1, 2, 3],
    )]);

    [, $report] = martyrImportRun($path, ['--max-serial' => '2']);

    expect($report['counters'])->toMatchArray(['rows' => 3, 'over_limit' => 1, 'created' => 2])
        ->and(DB::table('martyrs')->count())->toBe(2);
});

it('writes one audit entry that holds counters only', function () {
    $id = FakeNationalId::withChecksum();

    martyrImportRun(martyrImportFile([MARTYR_IMPORT_LIST_B, martyrImportListBRow(1, 'سامي خالد منير الحداد', $id)]));

    $entry = Activity::query()->where('event', 'imported')->sole();
    expect($entry->properties->get('created'))->toBe(1)
        ->and(json_encode($entry->properties, JSON_UNESCAPED_UNICODE))->not->toContain($id)->not->toContain('الحداد');
});

it('refuses a file it cannot trust', function (Closure $file) {
    [$code] = martyrImportRun($file());

    expect($code)->toBe(1)->and(DB::table('martyrs')->count())->toBe(0);
})->with([
    'not xlsx' => [fn (): string => 'list.csv'],
    'two filled sheets' => [fn (): string => test()->workbooks->write('two', ['a' => [MARTYR_IMPORT_LIST_B], 'b' => [MARTYR_IMPORT_LIST_B]])],
    'no header' => [fn (): string => martyrImportFile([['قائمة بلا عناوين']])],
]);

it('refuses an unknown governorate and a malformed limit', function () {
    $path = martyrImportFile([MARTYR_IMPORT_LIST_B]);

    expect(martyrImportRun($path, ['--governorate' => '999999'])[0])->toBe(1)
        ->and(martyrImportRun($path, ['--max-serial' => 'abc'])[0])->toBe(2);
});
