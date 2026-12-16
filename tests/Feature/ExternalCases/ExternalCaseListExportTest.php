<?php

use App\Enums\Currency;
use App\Enums\ExternalCaseStatus;
use App\Models\ExternalCase;
use App\Models\Governorate;
use App\Providers\ExportServiceProvider;
use App\Services\Export\Definitions\ExternalCasesExport;
use App\Services\Export\ExportConcurrencyGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeViteManifest;
use Tests\Support\StorageSnapshot;

uses(RefreshDatabase::class);

/** @return list<list<mixed>> */
function listXlsxRows(string $xlsx): array
{
    $path = tempnam(sys_get_temp_dir(), 'lx');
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
    FakeViteManifest::install();
    RateLimiter::clear('export');
    $this->alpha = Governorate::factory()->create();
    $this->north = Governorate::factory()->create();
    ExternalCase::factory()->count(2)->create(['governorate_id' => $this->alpha->id, 'amount' => '120.50', 'currency' => Currency::Usd]);
    ExternalCase::factory()->disbursed()->create(['governorate_id' => $this->alpha->id, 'amount' => '300', 'currency' => Currency::Ils]);
    ExternalCase::factory()->create(['governorate_id' => $this->north->id]);
    $this->exporter = Ext::user(['external_cases.view', 'external_cases.export'], $this->alpha);
});
afterEach(fn () => FakeViteManifest::remove());

it('is registered as a dedicated-route export and the shared route does not serve it', function () {
    expect(ExportServiceProvider::DEFINITIONS)->toContain(ExternalCasesExport::class);

    $this->actingAs($this->exporter)->get(route('exports.download', ['type' => ExternalCasesExport::KEY]))->assertNotFound();
});

it('streams the cases of the user governorate, no-store, one amount and one currency column each', function () {
    $before = StorageSnapshot::files();

    $response = $this->actingAs($this->exporter)->get(route('external-cases.export'))->assertOk();
    $rows = listXlsxRows($response->streamedContent());

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($rows[0])->toBe(array_values(__('external_cases.export.columns')))
        ->and($rows)->toHaveCount(4)
        ->and(array_slice($rows[0], 3, 4))->toBe(['المحافظة', 'القاطع', 'المنطقة', 'المهمة'])
        ->and(array_slice($rows[1], 3, 4))->toBe([$this->alpha->name, null, null, null])
        ->and(collect($rows)->skip(1)->pluck(8)->sort()->values()->all())->toBe(['دولار', 'دولار', 'شيكل'])
        ->and(StorageSnapshot::files())->toBe($before);
});

it('applies the list filters to the export', function () {
    $response = $this->actingAs($this->exporter)->get(route('external-cases.export', ['status' => 'disbursed']))->assertOk();
    $rows = listXlsxRows($response->streamedContent());

    expect($rows)->toHaveCount(2)->and($rows[1][9])->toBe(ExternalCaseStatus::Disbursed->label());
});

it('lets a user of every governorate export all of them', function () {
    $everywhere = Ext::user(['external_cases.view', 'external_cases.export', 'external_cases.all_governorates']);

    $rows = listXlsxRows($this->actingAs($everywhere)->get(route('external-cases.export'))->assertOk()->streamedContent());

    expect($rows)->toHaveCount(5);
});

it('audits the export with filter names only and the columns written', function () {
    $this->actingAs($this->exporter)->get(route('external-cases.export', ['status' => 'disbursed']))->assertOk()->streamedContent();

    $row = Activity::query()->where('log_name', 'export')->sole();
    expect($row->properties['table'])->toBe('external_cases')->and($row->properties['rows'])->toBe(1)
        ->and($row->properties['filter_keys'])->toBe(['status'])->and($row->properties['format'])->toBe('xlsx')
        ->and(json_encode($row->properties))->not->toContain('اسم');
});

it('refuses a concurrent export with a 429 and audits the refusal', function () {
    $lease = app(ExportConcurrencyGuard::class)->lease($this->exporter->id);

    $this->actingAs($this->exporter)->get(route('external-cases.export'))->assertStatus(429)->assertSee('لديك تصدير قيد التنفيذ');
    $lease->release();

    expect(Activity::query()->where('log_name', 'export')->sole()->properties['refused'])->toBe('user_busy');
});

it('refuses without the export permission, and a user with no governorate', function () {
    $this->actingAs(Ext::user(['external_cases.view'], $this->alpha))->get(route('external-cases.export'))->assertForbidden();
    $this->actingAs(Ext::user(['external_cases.view', 'external_cases.export']))->get(route('external-cases.export'))->assertForbidden();
});

it('rejects a malformed filter before streaming anything', function () {
    $this->actingAs($this->exporter)->get(route('external-cases.export', ['status' => 'nonsense']))->assertSessionHasErrors('status');
});

it('shows the export button only to a user who may export', function () {
    $page = fn ($user) => $this->actingAs($user)->get(route('external-cases.index'))->assertOk()->viewData('page')['props']['can'];

    expect($page($this->exporter)['export'])->toBeTrue()
        ->and($page(Ext::user(['external_cases.view'], $this->alpha))['export'])->toBeFalse();
});
