<?php

use App\Enums\Currency;
use App\Models\Governorate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\StorageSnapshot;

require_once __DIR__.'/CaseStudyReportHelpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    RateLimiter::clear('export');
});

/** @return list<list<string>> the data rows of the first sheet (below the heading row), cells as text */
function reportSheetRows(string $xlsx): array
{
    $path = tempnam(sys_get_temp_dir(), 'rpt');
    file_put_contents($path, $xlsx);
    $reader = new Reader;
    $reader->open($path);
    $rows = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = array_map('strval', $row->toArray());
        }
        break;
    }
    $reader->close();
    unlink($path);

    return array_slice($rows, 1);
}

function exportingReporter()
{
    return reporter('reports.view', 'reports.export');
}

it('exports the case-study report to Excel with one total row per currency', function () {
    $alpha = Governorate::factory()->create();
    disbursedStudyOn('2026-03-10', ['governorate_id' => $alpha->id, 'amount' => 100, 'currency' => Currency::Usd]);
    disbursedStudyOn('2026-03-11', ['governorate_id' => $alpha->id, 'amount' => 50, 'currency' => Currency::Usd]);
    disbursedStudyOn('2026-03-12', ['governorate_id' => $alpha->id, 'amount' => 30, 'currency' => Currency::Ils]);

    $response = $this->actingAs(exportingReporter())->get(route('exports.download', [
        'type' => 'report_case_studies', 'from' => '2026-03-01', 'to' => '2026-03-31',
    ]));
    $rows = reportSheetRows($response->streamedContent());

    $response->assertOk();
    expect($rows)->toHaveCount(4)
        ->and($rows[0])->toBe([$alpha->name, 'تم الصرف', '2', '150.00', 'دولار'])
        ->and($rows[1])->toBe([$alpha->name, 'تم الصرف', '1', '30.00', 'شيكل'])
        ->and($rows[2])->toBe(['الإجمالي', '', '2', '150.00', 'دولار'])
        ->and($rows[3])->toBe(['الإجمالي', '', '1', '30.00', 'شيكل']);
});

it('exports the disbursement report to Excel with the same totals as the page', function () {
    $alpha = Governorate::factory()->create();
    disbursedAt('2026-02-10 09:00:00', ['governorate_id' => $alpha->id, 'amount' => 75, 'currency' => Currency::Ils]);

    $rows = reportSheetRows($this->actingAs(exportingReporter())->get(route('exports.download', [
        'type' => 'report_disbursements', 'from' => '2026-02-01', 'to' => '2026-02-28',
    ]))->streamedContent());

    expect($rows)->toBe([
        [$alpha->name, '1', '75.00', 'شيكل'],
        ['الإجمالي', '0', '0.00', 'دولار'],
        ['الإجمالي', '1', '75.00', 'شيكل'],
    ]);
});

it('streams the PDF of both reports', function (string $type) {
    studyOn('2026-03-10', ['amount' => 10]);

    $response = $this->actingAs(exportingReporter())->get(route('exports.download', [
        'type' => $type, 'format' => 'pdf', 'from' => '2026-03-01', 'to' => '2026-03-31',
    ]));

    expect($response->streamedContent())->toStartWith('%PDF')
        ->and($response->headers->get('Content-Type'))->toContain('application/pdf');
})->with(['report_case_studies', 'report_disbursements']);

it('answers 403 to a user who may view reports but not export them', function (string $type) {
    $this->actingAs(reporter('reports.view'))->get(route('exports.download', ['type' => $type]))->assertForbidden();
})->with(['report_case_studies', 'report_disbursements']);

it('rejects a bad period and a status on the disbursement report', function () {
    $user = exportingReporter();

    $this->actingAs($user)->getJson(route('exports.download', ['type' => 'report_case_studies', 'from' => '2026-03-10', 'to' => '2026-03-01']))
        ->assertStatus(422)->assertJsonValidationErrors('to');
    $this->actingAs($user)->getJson(route('exports.download', ['type' => 'report_case_studies', 'status' => 'nope']))
        ->assertStatus(422)->assertJsonValidationErrors('status');
});

it('audits the export with the filter keys only and writes nothing under storage', function () {
    $before = StorageSnapshot::files();
    studyOn('2026-03-10', ['amount' => 10]);

    $this->actingAs(exportingReporter())->get(route('exports.download', [
        'type' => 'report_case_studies', 'from' => '2026-03-01', 'to' => '2026-03-31',
    ]))->streamedContent();

    $entry = Activity::query()->where('log_name', 'export')->sole();
    expect($entry->properties['type'])->toBe('report_case_studies')
        ->and($entry->properties['format'])->toBe('xlsx')
        ->and($entry->properties['filter_keys'])->toBe(['from', 'to'])
        ->and(StorageSnapshot::files())->toBe($before);
});
