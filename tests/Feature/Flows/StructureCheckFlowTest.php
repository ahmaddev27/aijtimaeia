<?php

use App\Enums\AuditEvent;
use App\Enums\Gender;
use App\Models\Person;
use App\Services\Lookups\LookupMapCache;
use App\Support\ArabicNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CaseStudyFormInput as Form;

uses(RefreshDatabase::class);

beforeEach(fn () => app(LookupMapCache::class)->forgetAll());

/** @return array<string, string> the text of every cell of each worksheet, by sheet name */
function stcFlowSheets(string $content): array
{
    $path = tempnam(sys_get_temp_dir(), 'stc-flow-read');
    file_put_contents($path, $content);
    $reader = new Reader;
    $reader->open($path);
    $sheets = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        $sheets[$sheet->getName()] = '';
        foreach ($sheet->getRowIterator() as $row) {
            $sheets[$sheet->getName()] .= implode("\n", array_map(strval(...), $row->toArray()))."\n";
        }
    }

    $reader->close();
    unlink($path);

    return $sheets;
}

it('takes a sheet from the check to the report', function () {
    $known = Person::factory()->create([
        'full_name' => 'رامي فادي الليموني',
        'search_name' => ArabicNormalizer::forSearch('رامي فادي الليموني'),
        'gender' => Gender::Male,
    ]);

    $path = tempnam(sys_get_temp_dir(), 'stc-flow');
    $writer = new Writer;
    $writer->openToFile($path);
    foreach ([['الاسم', 'الهوية', 'الجنس'], [$known->full_name, $known->national_id, 'ذكر'], ['وسيم كنعان الزنبقي', '', 'ذكر']] as $row) {
        $writer->addRow(Row::fromValues($row));
    }
    $writer->close();
    $file = new UploadedFile($path, 'list.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    $user = Form::user(['persons.view', 'persons.export']);
    $send = fn (string $route, array $fields = []) => $this->actingAs($user)->withHeader('Accept', 'application/json')
        ->post(route($route), ['file' => $file, ...$fields]);

    $report = $send('structure-check.check')->assertOk()
        ->assertJsonPath('summary.ok', 1)
        ->assertJsonPath('summary.missing', 1);

    $download = $send('structure-check.export', ['file_sha256' => $report->json('file_sha256')])->assertOk();
    $sheets = stcFlowSheets($download->streamedContent());

    expect(array_keys($sheets))->toBe(['الملخص', 'كل الأسطر', 'الاختلافات', 'غير موجود في الهيكل'])
        ->and($sheets['كل الأسطر'])->toContain($known->full_name, (string) $known->national_id, 'وسيم كنعان الزنبقي')
        ->and($sheets['غير موجود في الهيكل'])->toContain('وسيم كنعان الزنبقي')
        ->not->toContain($known->full_name)
        ->and(Activity::query()->where('event', AuditEvent::Exported->value)->count())->toBe(1);
});
