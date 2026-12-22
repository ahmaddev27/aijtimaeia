<?php

use App\Enums\Currency;
use App\Enums\ExternalCaseStatus;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\Governorate;
use App\Providers\ExportServiceProvider;
use App\Services\Export\Definitions\ExternalCaseBatchExport;
use App\Services\Export\ExportConcurrencyGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeNationalId;
use Tests\Support\StorageSnapshot;

uses(RefreshDatabase::class);

/** @return list<list<mixed>> */
function batchXlsxRows(string $xlsx): array
{
    $path = tempnam(sys_get_temp_dir(), 'bx');
    file_put_contents($path, $xlsx);
    $reader = new Reader;
    $reader->open($path);
    $rows = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
        break;
    }
    $reader->close();
    unlink($path);

    return $rows;
}

beforeEach(function () {
    RateLimiter::clear('export');
    $this->alpha = Governorate::factory()->create();
    $this->batch = ExternalCaseBatch::factory()->create(['governorate_id' => $this->alpha->id, 'batch_number' => 7, 'batch_year' => 2026]);
    // A leading zero is what proves the id is written as text.
    $this->ids = ['0'.substr(FakeNationalId::withChecksum(), 1), '0'.substr(FakeNationalId::withChecksum(), 1)];
    foreach ([['100.50', Currency::Usd, $this->ids[0]], ['300', Currency::Ils, $this->ids[1]]] as [$amount, $currency, $id]) {
        ExternalCase::factory()->create([
            'governorate_id' => $this->alpha->id, 'batch_id' => $this->batch->id, 'status' => ExternalCaseStatus::InBatch,
            'amount' => $amount, 'currency' => $currency, 'family_size' => 4,
            'person_snapshot' => ['full_name' => 'اسم تجريبي', 'national_id' => $id],
        ]);
    }
    $this->exporter = Ext::user(['external_cases.view', 'external_cases.export'], $this->alpha);
});

it('is registered as a dedicated-route export and the shared route does not serve it', function () {
    expect(ExportServiceProvider::DEFINITIONS)->toContain(ExternalCaseBatchExport::class);

    $this->actingAs($this->exporter)->get(route('exports.download', ['type' => ExternalCaseBatchExport::KEY]))->assertNotFound();
});

it('streams the workbook named by number and year, no-store, with the national id as text and amount and currency apart', function () {
    $before = StorageSnapshot::files();

    $response = $this->actingAs($this->exporter)->get(route('external-case-batches.excel', $this->batch))->assertOk();
    $rows = batchXlsxRows($response->streamedContent());

    expect($response->headers->get('Content-Disposition'))->toContain('7-2026.xlsx')->not->toContain('اسم')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($rows[0])->toBe(['م', 'الاسم', 'رقم الهوية', 'المحافظة', 'القاطع', 'المنطقة', 'المهمة', 'عدد الأفراد', 'المبلغ', 'العملة', 'رقم الصادر'])
        ->and($rows)->toHaveCount(3)
        ->and($rows[1][0])->toEqual(1)
        ->and($rows[1][2])->toBe($this->ids[0])
        ->and(array_slice($rows[1], 3, 4))->toBe([$this->alpha->name, '', '', ''])
        ->and($rows[1][8])->toEqual(100.5)->and($rows[1][9])->toBe('دولار')
        ->and($rows[2][2])->toBe($this->ids[1])->and($rows[2][9])->toBe('شيكل')
        ->and(StorageSnapshot::files())->toBe($before);
});

it('audits the export with the batch id as the only filter and the columns written', function () {
    $this->actingAs($this->exporter)->get(route('external-case-batches.excel', $this->batch))->assertOk()->streamedContent();

    $row = Activity::query()->where('log_name', 'export')->sole();
    expect($row->properties['table'])->toBe('external_case_batch')->and($row->properties['rows'])->toBe(2)
        ->and($row->properties['filter_keys'])->toBe(['batch_id'])->and($row->properties['format'])->toBe('xlsx')
        ->and($row->properties['columns'])->toBe(['serial', 'full_name', 'national_id', 'governorate', 'sector', 'region', 'task', 'family_size', 'amount', 'currency', 'outgoing_number'])
        ->and(json_encode($row->properties))->not->toContain('اسم تجريبي')->not->toContain($this->ids[0]);
});

it('refuses a concurrent export with a 429 and audits the refusal', function () {
    $lease = app(ExportConcurrencyGuard::class)->lease($this->exporter->id);

    $this->actingAs($this->exporter)->get(route('external-case-batches.excel', $this->batch))->assertStatus(429)->assertSee('لديك تصدير قيد التنفيذ');
    $lease->release();

    expect(Activity::query()->where('log_name', 'export')->sole()->properties['refused'])->toBe('user_busy');
});

it('answers 429 to the 11th export of a user within an hour', function () {
    $this->actingAs($this->exporter);

    foreach (range(1, 10) as $_) {
        $this->get(route('external-case-batches.excel', $this->batch))->assertOk()->streamedContent();
    }

    $this->get(route('external-case-batches.excel', $this->batch))->assertStatus(429);
});

it('refuses without the export permission', function () {
    $this->actingAs(Ext::user(['external_cases.view', 'external_cases.print'], $this->alpha))->get(route('external-case-batches.excel', $this->batch))->assertForbidden();
});

it('lists only the remaining cases on the batch page and in its Excel file after one case is deleted', function () {
    $gone = ExternalCase::query()->where('batch_id', $this->batch->id)->orderBy('id')->firstOrFail();
    $clerk = Ext::user(['external_cases.view', 'external_cases.delete', 'external_cases.export'], $this->alpha);

    $this->actingAs($clerk)->delete(route('external-cases.destroy', $gone))->assertSessionHasNoErrors();

    $this->get(route('external-case-batches.show', $this->batch))->assertInertia(fn ($page) => $page
        ->where('batch.number', '7/2026')->has('cases', 1)->where('cases.0.serial', 1)->where('cases.0.id', ExternalCase::query()->where('batch_id', $this->batch->id)->value('id')));
    $rows = batchXlsxRows($this->get(route('external-case-batches.excel', $this->batch))->streamedContent());
    expect($rows)->toHaveCount(2);
});
