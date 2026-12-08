<?php

use App\Enums\Currency;
use App\Enums\ExternalCaseStatus;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\Governorate;
use App\Services\Export\ExportConcurrencyGuard;
use App\Services\ExternalCases\ExternalCaseBatchPdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeNationalId;
use Tests\Support\StorageSnapshot;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->gaza = Governorate::factory()->create(['name' => 'الشمال']);
    $this->batch = ExternalCaseBatch::factory()->create(['governorate_id' => $this->gaza->id, 'batch_number' => 7, 'batch_year' => 2026]);
    $this->nationalId = FakeNationalId::withChecksum();
    foreach ([['100', Currency::Usd], ['40', Currency::Usd], ['300', Currency::Ils]] as [$amount, $currency]) {
        ExternalCase::factory()->create([
            'governorate_id' => $this->gaza->id, 'batch_id' => $this->batch->id, 'status' => ExternalCaseStatus::InBatch,
            'amount' => $amount, 'currency' => $currency,
            'person_snapshot' => ['full_name' => 'اسم تجريبي', 'national_id' => $this->nationalId],
        ]);
    }
    $this->printer = Ext::user(['external_cases.view', 'external_cases.print'], $this->gaza);
});

it('streams the pdf named by number and year only, no-store, and stores nothing', function () {
    $before = StorageSnapshot::files();

    $response = $this->actingAs($this->printer)->get(route('external-case-batches.pdf', $this->batch))->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toContain('7-2026.pdf')->not->toContain('اسم')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(substr($response->streamedContent(), 0, 5))->toBe('%PDF-')
        ->and(StorageSnapshot::files())->toBe($before);
});

it('builds the document with totals per currency and the issuer and governorate', function () {
    $document = app(ExternalCaseBatchPdfService::class)->document($this->batch, $this->printer);

    expect($document->batchNumber)->toBe('7/2026')->and($document->governorate)->toBe('الشمال')
        ->and($document->issuerName)->toBe($this->printer->name)
        ->and($document->totals)->toBe(['300 شيكل', '140 دولار'])
        ->and(array_column($document->rows, 'serial'))->toBe([1, 2, 3])
        ->and($document->rows[0]['amountText'])->toBe('100 دولار');
});

it('audits every print with the batch id only', function () {
    $this->actingAs($this->printer)->get(route('external-case-batches.pdf', $this->batch))->assertOk()->streamedContent();

    $row = Activity::query()->where('log_name', 'export')->sole();
    expect($row->properties['type'])->toBe('external_case_batch_pdf')->and($row->properties['external_case_batch_id'])->toBe($this->batch->id)
        ->and(json_encode($row->properties))->not->toContain('اسم تجريبي')->not->toContain($this->nationalId);
});

it('limits the print like the letter and refuses a second concurrent download', function () {
    expect(Route::getRoutes()->getByName('external-case-batches.pdf')->gatherMiddleware())->toContain('throttle:letter');

    $lease = app(ExportConcurrencyGuard::class)->lease($this->printer->id);
    $this->actingAs($this->printer)->get(route('external-case-batches.pdf', $this->batch))->assertStatus(429)->assertSee('لديك تصدير قيد التنفيذ');
    $lease->release();

    $entry = Activity::query()->where('log_name', 'export')->sole();
    expect($entry->properties['refused'])->toBe('user_busy')->and($entry->properties['rows'])->toBe(0);
});

it('rate limits the print at 120 a minute', function () {
    $this->actingAs($this->printer);
    foreach (range(1, 120) as $_) {
        $this->get(route('external-case-batches.pdf', 999999))->assertForbidden();
    }

    $this->get(route('external-case-batches.pdf', 999999))->assertStatus(429);
});
