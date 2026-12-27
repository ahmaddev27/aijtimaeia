<?php

use App\Enums\AuditEvent;
use App\Enums\Currency;
use App\Enums\SavedListLinkSource;
use App\Enums\SavedListWaitReason;
use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Models\Person;
use App\Models\SavedList;
use App\Models\SavedListRow;
use App\Models\User;
use App\Services\Lookups\LookupMapCache;
use App\Services\SavedListRowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CaseStudyFormInput as Form;

uses(RefreshDatabase::class);

beforeEach(fn () => app(LookupMapCache::class)->forgetAll());

const SL_EXPORT_HEADINGS = [
    'م', 'الاسم في الملف', 'رقم الهوية في الملف', 'الجوال', 'جوال آخر', 'التاريخ', 'المهمة', 'المحافظة', 'القاطع في الملف',
    'المنطقة في الملف', 'الجنس', 'الحالة', 'طريقة الربط أو سبب التعليق', 'ما يختلف عن الهيكل', 'الاسم في الهيكل',
    'رقم الهوية في الهيكل', 'المحافظة في الهيكل', 'القاطع', 'المنطقة', 'المهمة في الهيكل',
];

const SL_EXPORT_AID_HEADINGS = ['عدد المساعدات', 'تاريخ آخر مساعدة', 'ملاحظة'];

function slExportUser(array $extra = []): User
{
    return Form::user(['persons.view', 'saved_lists.view', 'persons.export', ...$extra]);
}

/** @param  list<array<string, mixed>>  $rows */
function slExportList(array $rows): SavedList
{
    $list = SavedList::query()->create(['name' => 'كشف التنزيل', 'name_key' => 'كشف التنزيل']);
    $file = $list->files()->create(['file_sha256' => str_repeat('a', 64), 'sheet_index' => 0, 'file_name' => 'list.xlsx', 'rows_count' => count($rows)]);

    foreach ($rows as $index => $row) {
        SavedListRow::query()->create(['saved_list_id' => $list->id, 'saved_list_file_id' => $file->id, 'row_number' => $index + 2, ...$row]);
    }

    return $list;
}

/** @return array<string, mixed> */
function slExportLinked(Person $person, array $values = []): array
{
    return ['name' => $person->full_name, 'person_id' => $person->id, 'link_source' => SavedListLinkSource::Id, ...$values];
}

/** @return array{string, list<list<mixed>>} the name of the worksheet and every row, padded to the heading row */
function slExportSheet(User $user, SavedList $list): array
{
    $response = test()->actingAs($user)->get(route('saved-lists.export', $list->id))->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('Content-Disposition'))->toContain('saved-list-');
    $path = tempnam(sys_get_temp_dir(), 'sl-read');
    file_put_contents($path, $response->streamedContent());
    $reader = new Reader;
    $reader->open($path);
    $rows = [];
    $name = '';

    foreach ($reader->getSheetIterator() as $sheet) {
        $name = $sheet->getName();
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = array_pad($row->toArray(), count($rows[0] ?? []), '');
        }
    }

    $reader->close();
    unlink($path);

    return [$name, $rows];
}

/** @return list<list<mixed>> */
function slExportRows(User $user, SavedList $list): array
{
    return slExportSheet($user, $list)[1];
}

it('names the worksheet after the list, as far as Excel allows', function (string $name, string $expected) {
    $list = slExportList([]);
    $list->update(['name' => $name]);

    expect(slExportSheet(slExportUser(), $list)[0])->toBe($expected);
})->with([
    'a plain name' => ['كشف التنزيل', 'كشف التنزيل'],
    'forbidden characters' => ["'كشف [أ]: ب/ج\\د?*'", 'كشف أ بجد'],
    'more than 31 characters' => [str_repeat('س', 30).' ص', str_repeat('س', 30)],
    'only forbidden characters' => ["[]:*?/\\'", 'الكشف'],
]);

it('shows the ID the registry keeps as it was written', function () {
    $person = Person::factory()->create(['national_id' => null, 'national_id_raw' => '12345']);

    $rows = slExportRows(slExportUser(), slExportList([slExportLinked($person)]));

    expect($rows[1][15])->toBe('12345');
});

it('writes no date for a row whose date the user emptied', function () {
    $list = slExportList([['name' => 'نادر الطويل', 'event_date' => '2024-03-05', 'event_date_text' => '05-03-2024', 'wait_reason' => SavedListWaitReason::ShortName]]);

    app(SavedListRowService::class)->edit($list->id, (int) $list->rows()->value('id'), [
        'name' => 'نادر الطويل', 'national_id_text' => null, 'phone_text' => null, 'phone_secondary_text' => null,
        'governorate_text' => null, 'sector_text' => null, 'region_text' => null, 'task_text' => null,
        'gender_text' => null, 'event_date' => null,
    ], slExportUser());

    expect(slExportRows(slExportUser(), $list)[1][5])->toBe('');
});

it('writes what the file said beside what the registry holds, row by row', function () {
    $governorate = Governorate::factory()->create(['name' => 'محافظة التنزيل التجريبية', 'name_normalized' => 'محافظة التنزيل التجريبية']);
    $linked = Person::factory()->create(['full_name' => 'باسم نادر الزيتوني', 'governorate_id' => $governorate->id]);
    $deleted = tap(Person::factory()->create(['full_name' => 'ماهر وسيم البرتقالي']))->delete();
    $list = slExportList([
        slExportLinked($linked, [
            'national_id_text' => '012345678', // @fake-pii
            'phone_text' => '0590000001', // @fake-pii
            'event_date' => '2024-05-01',
            'task_text' => 'مهمة تجريبية',
            'governorate_text' => 'كما في الملف',
        ]),
        ['name' => 'نادر الطويل', 'event_date_text' => 'قبل العيد', 'wait_reason' => SavedListWaitReason::ShortName],
        slExportLinked($deleted),
    ]);

    $rows = slExportRows(slExportUser(), $list);

    expect($rows)->toHaveCount(4)
        ->and($rows[0])->toBe(SL_EXPORT_HEADINGS)
        ->and(array_slice($rows[1], 0, 17))->toBe([
            1, 'باسم نادر الزيتوني',
            '012345678', // @fake-pii
            '0590000001', // @fake-pii
            '', '01-05-2024', 'مهمة تجريبية', 'كما في الملف', '', '', '', 'موجود في الهيكل', 'برقم الهوية', '',
            'باسم نادر الزيتوني', $linked->national_id, $governorate->name,
        ])
        ->and(array_slice($rows[2], 0, 16))->toBe([
            2, 'نادر الطويل', '', '', '', 'قبل العيد', '', '', '', '', '', 'يحتاج اختياراً', 'الاسم أقل من ثلاثة أسماء', '', '', '',
        ])
        ->and($rows[3][11])->toBe('محذوف من الهيكل');
});

it('adds the aid columns only for a user who may see case studies', function () {
    $person = Person::factory()->create(['full_name' => 'باسم نادر الزيتوني']);
    CaseStudy::factory()->disbursed()->create([
        'person_id' => $person->id,
        'amount' => 150,
        'currency' => Currency::Ils,
        'disbursed_at' => '2026-03-10 09:00:00',
        'person_snapshot' => ['full_name' => $person->full_name, 'national_id' => $person->national_id],
    ]);
    $list = slExportList([slExportLinked($person), ['name' => 'نادر الطويل', 'wait_reason' => SavedListWaitReason::ShortName]]);

    $rows = slExportRows(slExportUser(['case_studies.view']), $list);

    expect($rows[0])->toBe([...SL_EXPORT_HEADINGS, ...SL_EXPORT_AID_HEADINGS])
        ->and($rows[1][20])->toBe(1)
        ->and($rows[1][21])->toBe('10-03-2026')
        ->and(array_slice($rows[2], 20))->toBe(['', '', '']);
});

it('audits the download as one export without a name', function () {
    $person = Person::factory()->create(['full_name' => 'باسم نادر الزيتوني']);

    slExportRows(slExportUser(), slExportList([slExportLinked($person)]));

    $entry = Activity::query()->where('event', AuditEvent::Exported->value)->sole();
    expect($entry->properties->toArray())->toMatchArray(['table' => 'saved_list', 'rows' => 1, 'filter_keys' => ['saved_list_id']])
        ->and(json_encode($entry->properties, JSON_UNESCAPED_UNICODE))->not->toContain('الزيتوني')->not->toContain($person->national_id);
});

it('is served by its own route only', function () {
    $this->actingAs(slExportUser())->get(route('exports.download', ['type' => 'saved_list', 'format' => 'xlsx']))->assertNotFound();
});
