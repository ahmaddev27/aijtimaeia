<?php

use App\Enums\AuditEvent;
use App\Enums\Currency;
use App\Models\CaseStudy;
use App\Models\ExternalCase;
use App\Models\ExternalPerson;
use App\Models\Governorate;
use App\Models\Person;
use App\Models\User;
use App\Services\Lookups\LookupMapCache;
use App\Support\ArabicNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CaseStudyFormInput as Form;

uses(RefreshDatabase::class);

beforeEach(fn () => app(LookupMapCache::class)->forgetAll());

const SC_RECEIVED_HEADINGS = ['الرقم في الكشف', 'سطر الملف', 'الاسم في الملف', 'الاسم في السجل', 'رقم الهوية', 'الهوية في الملف', 'المحافظة', 'القاطع', 'المنطقة', 'المهمة', 'عدد المرات', 'تواريخ الاستلام', 'المبالغ', 'أرقام الدراسات', 'النوع', 'ملاحظات'];

const SC_NOT_RECEIVED_HEADINGS = ['الرقم في الكشف', 'سطر الملف', 'الاسم في الملف', 'الاسم في السجل', 'رقم الهوية', 'الهوية في الملف', 'المحافظة', 'القاطع', 'المنطقة', 'المهمة', 'السبب', 'ملاحظات'];

const SC_REVIEW_HEADINGS = ['الرقم في الكشف', 'سطر الملف', 'الاسم في الملف', 'الهوية في الملف', 'سبب الحاجة إلى التأكيد', 'الأسماء القريبة', 'ملاحظات'];

function scExportUser(): User
{
    return Form::user(['case_studies.view', 'persons.view', 'case_studies.export']);
}

/**
 * @param  list<string>  $header
 * @param  list<list<string>>  $rows
 */
function scExportFile(array $header, array $rows): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'sc-export');
    $writer = new Writer;
    $writer->openToFile($path);

    foreach ([$header, ...$rows] as $row) {
        $writer->addRow(Row::fromValues($row));
    }

    $writer->close();

    return new UploadedFile($path, 'list.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

function scExportDownload(User $user, UploadedFile $file): TestResponse
{
    return test()->actingAs($user)->withHeader('Accept', 'application/json')->post(route('sheet-check.export'), [
        'file' => $file,
        'file_sha256' => hash_file('sha256', $file->getRealPath()),
    ]);
}

/**
 * Every cell of the download, each row padded to the width of its heading row.
 *
 * @return array<string, list<list<mixed>>> by sheet name
 */
function scExportSheets(string $content): array
{
    $path = tempnam(sys_get_temp_dir(), 'sc-read');
    file_put_contents($path, $content);
    $reader = new Reader;
    $reader->open($path);
    $sheets = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        $rows = [];
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = array_pad($row->toArray(), count($rows[0] ?? []), '');
        }
        $sheets[$sheet->getName()] = $rows;
    }

    $reader->close();
    unlink($path);

    return $sheets;
}

function scExportPerson(string $name, array $attributes = []): Person
{
    return Person::factory()->create(['full_name' => $name, 'search_name' => ArabicNormalizer::forSearch($name), ...$attributes]);
}

function scExportPaid(Person $person): CaseStudy
{
    return CaseStudy::factory()->disbursed()->create([
        'person_id' => $person->id,
        'outgoing_number' => 7341,
        'amount' => 150,
        'currency' => Currency::Ils,
        'disbursed_at' => '2026-03-10 09:00:00',
        'person_snapshot' => ['full_name' => $person->full_name, 'national_id' => $person->national_id],
    ]);
}

it('writes who received and who did not, cell by cell, in the order of the file', function () {
    $governorate = Governorate::factory()->create(['name' => 'محافظة الفحص التجريبية', 'name_normalized' => 'محافظة الفحص التجريبية']);
    $paid = scExportPerson('باسم نادر الزيتوني', ['governorate_id' => $governorate->id]);
    $unpaid = scExportPerson('ماهر وسيم البرتقالي', ['governorate_id' => $governorate->id]);
    scExportPaid($paid);
    $file = scExportFile(['م', 'الاسم', 'رقم الهوية'], [
        ['1', $paid->full_name, $paid->national_id],
        ['2', $unpaid->full_name, ''],
        ['3', 'سلوى منير العنابي', ''],
        ['4', $paid->full_name, $paid->national_id],
    ]);

    $response = scExportDownload(scExportUser(), $file)->assertOk();
    $sheets = scExportSheets($response->streamedContent());

    expect($response->headers->get('Content-Disposition'))->toContain('sheet-check-')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(array_keys($sheets))->toBe(['استلم', 'لم يستلم'])
        ->and($sheets['استلم'])->toHaveCount(2)
        ->and($sheets['استلم'][0])->toBe(SC_RECEIVED_HEADINGS)
        ->and(array_slice($sheets['استلم'][1], 0, 13))->toBe(['1', 2, $paid->full_name, $paid->full_name, $paid->national_id, $paid->national_id, $governorate->name, '', '', '', 1, '10-03-2026', '150 شيكل'])
        ->and($sheets['استلم'][1][13])->toContain('7341')
        ->and($sheets['استلم'][1][14])->toBe('دراسة حالة')
        ->and($sheets['استلم'][1][15])->toContain('مكرر في الملف')->toContain('5')
        ->and($sheets['لم يستلم'])->toBe([
            SC_NOT_RECEIVED_HEADINGS,
            ['2', 3, $unpaid->full_name, $unpaid->full_name, $unpaid->national_id, '', $governorate->name, '', '', '', 'لا توجد له دراسة', ''],
            ['3', 4, 'سلوى منير العنابي', '', '', '', '', '', '', '', 'غير موجود في السجل', ''],
        ]);
});

it('adds the sheet of rows to confirm only when there is one', function () {
    scExportPerson('رامي فادي الليموني');
    scExportPaid(scExportPerson('رامي فادي الليموني'));

    $sheets = scExportSheets(scExportDownload(scExportUser(), scExportFile(['الاسم'], [['رامي فادي الليموني']]))->assertOk()->streamedContent());

    expect(array_keys($sheets))->toBe(['استلم', 'لم يستلم', 'يحتاج تأكيد'])
        ->and($sheets['استلم'])->toBe([SC_RECEIVED_HEADINGS])
        ->and($sheets['لم يستلم'])->toBe([SC_NOT_RECEIVED_HEADINGS])
        ->and($sheets['يحتاج تأكيد'][0])->toBe(SC_REVIEW_HEADINGS)
        ->and(array_slice($sheets['يحتاج تأكيد'][1], 0, 5))->toBe(['', 2, 'رامي فادي الليموني', '', 'أكثر من شخص بهذا الاسم'])
        ->and($sheets['يحتاج تأكيد'][1][5])->toContain(' - استلم')->toContain(' - لم يستلم')->toContain(' | ');
});

it('audits the download as one export with counts, and as no check', function () {
    $paid = scExportPerson('باسم نادر الزيتوني');
    scExportPaid($paid);

    scExportDownload(scExportUser(), scExportFile(['الاسم'], [[$paid->full_name], ['سلوى منير العنابي']]))->assertOk()->streamedContent();

    $entries = Activity::query()->where('event', AuditEvent::Exported->value)->get();
    expect($entries)->toHaveCount(1)
        ->and($entries[0]->properties->toArray())->toMatchArray(['table' => 'sheet_check', 'rows' => 2, 'received' => 1, 'not_received' => 1, 'review' => 0])
        ->and(json_encode($entries[0]->properties, JSON_UNESCAPED_UNICODE))->not->toContain('الزيتوني')->not->toContain($paid->national_id)
        ->and(Activity::query()->where('event', AuditEvent::Checked->value)->count())->toBe(0);
});

it('puts nothing of a hidden humanitarian record into the workbook', function () {
    $governorate = Governorate::factory()->create(['name' => 'محافظة الفحص المخفية', 'name_normalized' => 'محافظة الفحص المخفية']);
    $name = 'جميل كنان السفرجلي';
    $hidden = ExternalPerson::factory()->create(['full_name' => $name, 'search_name' => ArabicNormalizer::forSearch($name), 'governorate_id' => $governorate->id]);
    ExternalCase::factory()->disbursed()->create(['external_person_id' => $hidden->id, 'governorate_id' => $governorate->id, 'outgoing_number' => 9182]);

    $sheets = scExportSheets(scExportDownload(scExportUser(), scExportFile(['الاسم'], [[$name]]))->assertOk()->streamedContent());

    expect($sheets['يحتاج تأكيد'][1][5])->toBe('')
        ->and(json_encode($sheets, JSON_UNESCAPED_UNICODE))
        ->not->toContain($hidden->national_id)
        ->not->toContain('9182')
        ->not->toContain($governorate->name);
});

it('refuses a download when there is no column to look in', function () {
    $file = scExportFile(['الاسم'], [['باسم نادر الزيتوني']]);

    test()->actingAs(scExportUser())->withHeader('Accept', 'application/json')->post(route('sheet-check.export'), [
        'file' => $file,
        'file_sha256' => hash_file('sha256', $file->getRealPath()),
        'name_column' => -1,
        'id_column' => -1,
    ])->assertUnprocessable()->assertJsonPath('errors.file.0', __('sheet_check.errors.needs_columns'));
});
