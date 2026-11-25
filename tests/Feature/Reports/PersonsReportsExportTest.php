<?php

use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;
use App\Models\DataReview;
use App\Models\Governorate;
use App\Models\Person;
use App\Models\Region;
use App\Models\Sector;
use App\Models\User;
use App\Services\Export\Definitions\DataQualityReportExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\Support\StorageSnapshot;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    Queue::fake();
    RateLimiter::clear('export');
});

function exportUser(string ...$permissions): User
{
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    return User::factory()->create()->givePermissionTo($permissions);
}

/** @return list<list<mixed>> every row of the first sheet */
function personReportSheet(string $xlsx): array
{
    $path = tempnam(sys_get_temp_dir(), 'rpt');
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

it('exports the structure report as Excel with the filter in the header and one row per region', function () {
    $governorate = Governorate::factory()->create();
    $sector = Sector::factory()->create(['governorate_id' => $governorate->id]);
    $first = Region::factory()->create(['sector_id' => $sector->id]);
    $second = Region::factory()->create(['sector_id' => $sector->id]);
    Person::factory()->count(2)->create(['governorate_id' => $governorate->id, 'sector_id' => $sector->id, 'region_id' => $first->id]);
    Person::factory()->count(3)->create(['governorate_id' => $governorate->id, 'sector_id' => $sector->id, 'region_id' => $second->id]);
    Person::factory()->create();

    $response = $this->actingAs(exportUser('reports.export'))
        ->get(route('exports.download', ['type' => 'persons_structure', 'governorate_id' => $governorate->id]));
    $rows = personReportSheet($response->streamedContent());

    $response->assertOk();
    expect($rows[1][0])->toContain($governorate->name)
        ->and(array_slice($rows, 5))->toHaveCount(2)
        ->and(array_sum(array_column(array_slice($rows, 5), 3)))->toBe(5);
});

it('exports each report as Excel for a user with reports.export', function (string $type) {
    $response = $this->actingAs(exportUser('reports.export', 'data_review.manage'))->get(route('exports.download', ['type' => $type]));

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('spreadsheetml');
})->with(['persons_structure', 'persons_tasks', 'persons_lists', 'persons_quality']);

it('exports the data quality report with the review counts', function () {
    DataReview::factory()->count(2)->create(['type' => DataReviewType::NameConflict, 'status' => DataReviewStatus::Open]);

    $rows = personReportSheet($this->actingAs(exportUser('reports.export', 'data_review.manage'))
        ->get(route('exports.download', ['type' => 'persons_quality']))->streamedContent());
    $found = array_values(array_filter($rows, fn (array $row): bool => ($row[1] ?? null) === DataReviewType::NameConflict->label() && ($row[2] ?? null) === DataReviewStatus::Open->label()));

    expect($found)->toHaveCount(1)->and($found[0][3])->toBe(2);
});

it('answers 403 to every persons report export without reports.export', function (string $type) {
    $this->actingAs(exportUser('reports.view', 'data_review.manage'))->get(route('exports.download', ['type' => $type]))->assertForbidden();
})->with(['persons_structure', 'persons_tasks', 'persons_lists', 'persons_quality']);

it('answers 403 to the quality export unless the user also holds data_review.manage', function () {
    $this->actingAs(exportUser('reports.export'))->get(route('exports.download', ['type' => 'persons_quality']))->assertForbidden();
});

it('streams a PDF of a report and writes nothing under storage', function () {
    Person::factory()->count(2)->create();
    $before = StorageSnapshot::files();

    $response = $this->actingAs(exportUser('reports.export'))->get(route('exports.download', ['type' => 'persons_tasks', 'format' => 'pdf']));
    $content = $response->streamedContent();

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('application/pdf')
        ->and(substr($content, 0, 4))->toBe('%PDF')
        ->and(StorageSnapshot::files())->toBe($before);
});

it('refuses a PDF above the row limit', function () {
    config(['letter.max_pdf_rows' => 1]);
    $governorate = Governorate::factory()->create();
    Person::factory()->count(2)->create(['governorate_id' => $governorate->id]);
    Person::factory()->count(2)->create();

    $this->actingAs(exportUser('reports.export'))
        ->getJson(route('exports.download', ['type' => 'persons_structure', 'format' => 'pdf']))
        ->assertStatus(422);
});

it('audits the export with the filter keys and never a name', function () {
    $governorate = Governorate::factory()->create();

    $this->actingAs(exportUser('reports.export'))
        ->get(route('exports.download', ['type' => 'persons_tasks', 'governorate_id' => $governorate->id]))->streamedContent();

    $entry = Activity::query()->where('log_name', 'export')->latest('id')->firstOrFail();

    expect(json_encode($entry->properties))->toContain('governorate_id')->not->toContain($governorate->name);
});

it('prints the footnote about review items without a person in the Excel header and the PDF filter lines', function () {
    $user = exportUser('reports.export', 'data_review.manage');
    $note = __('reports_persons.reviews_note');

    $rows = personReportSheet($this->actingAs($user)->get(route('exports.download', ['type' => 'persons_quality']))->streamedContent());
    $printed = collect($rows)->flatten()->contains(fn ($cell): bool => is_string($cell) && str_contains($cell, $note));
    $lines = app(DataQualityReportExport::class)->filterLines(app(DataQualityReportExport::class)->criteria([], $user));

    expect($printed)->toBeTrue()->and($lines)->toContain($note);
});
