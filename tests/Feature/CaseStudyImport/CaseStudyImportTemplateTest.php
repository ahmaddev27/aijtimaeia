<?php

use App\Models\Committee;
use App\Models\Governorate;
use App\Models\User;
use App\Services\Export\Definitions\CaseStudyImportTemplateExport;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\BudgetTestKit as Kit;
use Tests\Support\CaseImportWorkbook as Book;
use Tests\Support\CaseStudyFormInput as Form;
use Tests\Support\FakeViteManifest;
use Tests\Support\StorageSnapshot;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    app(LookupMapCache::class)->forgetAll();
});
afterEach(fn () => FakeViteManifest::remove());

/** @return array<string, list<list<mixed>>> the rows of every sheet of the downloaded workbook, by sheet name */
function templateSheets(string $content): array
{
    $path = tempnam(sys_get_temp_dir(), 'template');
    file_put_contents($path, $content);
    $reader = new Reader;
    $reader->open($path);
    $sheets = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $sheets[$sheet->getName()][] = $row->toArray();
        }
    }

    $reader->close();
    unlink($path);

    return $sheets;
}

it('streams the template with the sheet to fill, the instructions and the allowed values', function () {
    $governorate = Governorate::factory()->create();
    $active = Committee::factory()->create(['is_active' => true]);
    $inactive = Committee::factory()->create(['is_active' => false]);
    [$fund] = Kit::seedFunds();
    app(LookupMapCache::class)->forgetAll();
    $storage = StorageSnapshot::files();

    $response = $this->actingAs(Form::user(['case_studies.import']))->get(route('case-studies.import.template'))->assertOk();
    $sheets = templateSheets($response->streamedContent());

    expect(array_keys($sheets))->toBe(['دراسات الحالة', 'التعليمات', 'القيم المسموحة'])
        ->and($sheets['دراسات الحالة'])->toHaveCount(1)
        ->and($sheets['دراسات الحالة'][0])->toBe(Book::headers())
        ->and($sheets['التعليمات'])->toHaveCount(count(Book::headers()) + 1)
        ->and(collect($sheets['القيم المسموحة'])->flatten()->all())->toContain($governorate->name, $fund->name, 'شيكل', 'أنثى', $active->name)
        ->and(collect($sheets['القيم المسموحة'])->flatten()->all())->not->toContain($inactive->name)
        ->and(collect($sheets['التعليمات'])->pluck(0)->all())->toContain('الجهة المرسلة')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(StorageSnapshot::files())->toBe($storage);
});

it('lists every governorate and every active fund under «جهة الصرف» in the allowed values', function () {
    $governorate = Governorate::factory()->create();
    [$fund] = Kit::seedFunds();
    app(LookupMapCache::class)->forgetAll();

    $response = $this->actingAs(Form::user(['case_studies.import']))->get(route('case-studies.import.template'))->assertOk();
    $allowed = templateSheets($response->streamedContent())['القيم المسموحة'];
    $sourceColumn = array_search('جهة الصرف (المحافظات والبنود)', $allowed[0], true);
    $governorateColumn = array_search('المحافظات (عمود المحافظة)', $allowed[0], true);

    expect($sourceColumn)->toBeInt()
        ->and($governorateColumn)->toBeInt()
        ->and(collect($allowed)->skip(1)->pluck($sourceColumn)->filter()->all())->toContain($governorate->name, $fund->name)
        ->and(collect($allowed)->skip(1)->pluck($governorateColumn)->filter()->all())->toContain($governorate->name)->not->toContain($fund->name);
});

it('audits the template download as an export of the template', function () {
    $this->actingAs(Form::user(['case_studies.import']))->get(route('case-studies.import.template'))->assertOk()->streamedContent();

    $entry = Activity::query()->where('log_name', 'export')->latest('id')->firstOrFail();

    expect($entry->properties['type'])->toBe(CaseStudyImportTemplateExport::KEY);
});

it('says in the instructions which columns are required', function () {
    $response = $this->actingAs(Form::user(['case_studies.import']))->get(route('case-studies.import.template'))->assertOk();
    $instructions = collect(templateSheets($response->streamedContent())['التعليمات'])->skip(1)->keyBy(0);

    expect($instructions['رقم الهوية'][1])->toBe('مطلوب')
        ->and($instructions['رقم الجوال'][1])->toBe('اختياري')
        ->and(trim((string) $instructions['رقم الهوية'][3]))->toBe('');
});

it('refuses the template to a user without the import permission and hides it from the shared export route', function () {
    $this->actingAs(User::factory()->create())->get(route('case-studies.import.template'))->assertForbidden();

    $this->actingAs(Form::user(['case_studies.import']))
        ->get(route('exports.download', ['type' => CaseStudyImportTemplateExport::KEY]))->assertNotFound();
});
