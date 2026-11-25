<?php

use App\Enums\Currency;
use App\Models\CaseStudy;
use App\Models\User;
use App\Repositories\Contracts\PendingCaseStudyRepository;
use App\Services\CaseStudies\PendingQueueFilters;
use App\Services\Export\Definitions\PendingCaseStudiesExport;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    RateLimiter::clear('export');
});

function pendingExporter(string ...$permissions): User
{
    return tap(User::factory()->create())->givePermissionTo($permissions);
}

/** @return list<list<mixed>> every row of the first sheet */
function pendingSheetRows(string $xlsx): array
{
    $path = tempnam(sys_get_temp_dir(), 'pnd');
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

it('answers 403 with only one of the two permissions, and 403 with none', function (array $permissions) {
    $user = pendingExporter(...$permissions);

    $this->actingAs($user)->get(route('exports.download', ['type' => PendingCaseStudiesExport::KEY]))->assertForbidden();
    $this->actingAs($user)->get(route('exports.download', ['type' => PendingCaseStudiesExport::KEY, 'format' => 'pdf']))->assertForbidden();
})->with([
    'none' => [[]],
    'view only' => [['disbursements.view']],
    'export only' => [['case_studies.export']],
]);

it('streams the filtered queue, oldest first, one row per study', function () {
    CaseStudy::factory()->create(['created_at' => now()->subDay(), 'person_snapshot' => ['full_name' => 'الثاني'], 'amount' => 75, 'currency' => Currency::Ils]);
    $older = CaseStudy::factory()->create(['created_at' => now()->subDays(2), 'person_snapshot' => ['full_name' => 'الأول'], 'amount' => 50, 'currency' => Currency::Usd]);
    CaseStudy::factory()->disbursed()->create();
    CaseStudy::factory()->create()->delete();

    $response = $this->actingAs(pendingExporter('disbursements.view', 'case_studies.export'))
        ->get(route('exports.download', ['type' => PendingCaseStudiesExport::KEY]));
    $rows = array_slice(pendingSheetRows($response->streamedContent()), 5);

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('spreadsheetml')
        ->and($rows)->toHaveCount(2)
        ->and($rows[0][0])->toBe($older->outgoing_number.'/'.$older->outgoing_year)
        ->and($rows[0][1])->toBe('الأول')
        ->and($rows[0][4])->toBe(Currency::Usd->label())
        ->and($rows[1][1])->toBe('الثاني')
        ->and($rows[1][4])->toBe(Currency::Ils->label());
});

it('applies the screen filters to the export', function () {
    CaseStudy::factory()->create(['currency' => Currency::Usd]);
    CaseStudy::factory()->count(2)->create(['currency' => Currency::Ils]);

    $response = $this->actingAs(pendingExporter('disbursements.view', 'case_studies.export'))
        ->get(route('exports.download', ['type' => PendingCaseStudiesExport::KEY, 'currency' => 'ILS']));

    expect(array_slice(pendingSheetRows($response->streamedContent()), 5))->toHaveCount(2);
});

it('validates the filters', function () {
    $this->actingAs(pendingExporter('disbursements.view', 'case_studies.export'))
        ->getJson(route('exports.download', ['type' => PendingCaseStudiesExport::KEY, 'currency' => 'EUR']))
        ->assertStatus(422)->assertJsonValidationErrors('currency');
});

it('audits the export with the filter keys only', function () {
    CaseStudy::factory()->create(['currency' => Currency::Ils]);

    $this->actingAs(pendingExporter('disbursements.view', 'case_studies.export'))
        ->get(route('exports.download', ['type' => PendingCaseStudiesExport::KEY, 'currency' => 'ILS']))
        ->streamedContent();

    $entry = Activity::query()->where('log_name', 'export')->sole();
    expect($entry->properties['type'])->toBe(PendingCaseStudiesExport::KEY)
        ->and($entry->properties['rows'])->toBe(1)
        ->and($entry->properties['filter_keys'])->toBe(['currency']);
});

it('walks the queue in keyset batches without losing or repeating a row, ties on created_at included', function () {
    $moment = now()->subDay()->startOfSecond();
    $tied = CaseStudy::factory()->count(3)->create(['created_at' => $moment]);
    $later = CaseStudy::factory()->count(2)->create(['created_at' => $moment->copy()->addMinute()]);
    $expected = $tied->pluck('id')->merge($later->pluck('id'))->all();
    $repository = app(PendingCaseStudyRepository::class);

    $seen = [];
    $after = null;
    do {
        $batch = $repository->batchAfter(new PendingQueueFilters, $after, 2);
        foreach ($batch as $study) {
            $seen[] = $study->id;
            $after = [(string) $study->getRawOriginal('created_at'), $study->id];
        }
    } while ($batch->count() === 2);

    expect($seen)->toBe($expected);
});
