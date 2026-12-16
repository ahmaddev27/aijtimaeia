<?php

use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Models\OrgTask;
use App\Models\Person;
use App\Models\Region;
use App\Models\Sector;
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
    [$firstGov, $secondGov] = Governorate::factory()->count(2)->create();
    CaseStudy::factory()->create(['created_at' => now()->subDay(), 'person_snapshot' => ['full_name' => 'الثاني'], 'governorate_id' => $secondGov->id]);
    $older = CaseStudy::factory()->create(['created_at' => now()->subDays(2), 'person_snapshot' => ['full_name' => 'الأول'], 'governorate_id' => $firstGov->id, 'proposed_amount' => '150.00', 'proposed_currency' => 'ILS']);
    CaseStudy::factory()->disbursed()->create();
    CaseStudy::factory()->create()->delete();

    $response = $this->actingAs(pendingExporter('disbursements.view', 'case_studies.export'))
        ->get(route('exports.download', ['type' => PendingCaseStudiesExport::KEY]));
    $rows = array_slice(pendingSheetRows($response->streamedContent()), 1);

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('spreadsheetml')
        ->and($rows)->toHaveCount(2)
        ->and($rows[0][0])->toBe($older->outgoing_number.'/'.$older->outgoing_year)
        ->and($rows[0][1])->toBe('الأول')
        ->and($rows[0])->toHaveCount(9)
        ->and($rows[0][2])->toBe('150 شيكل')
        ->and($rows[0][3])->toBe($firstGov->name)
        ->and($rows[1][1])->toBe('الثاني')
        ->and($rows[1][3])->toBe($secondGov->name);
});

it('applies the screen filters to the export', function () {
    [$alphaGov, $otherGov] = Governorate::factory()->count(2)->create();
    CaseStudy::factory()->create(['governorate_id' => $otherGov->id]);
    CaseStudy::factory()->count(2)->create(['governorate_id' => $alphaGov->id]);

    $response = $this->actingAs(pendingExporter('disbursements.view', 'case_studies.export'))
        ->get(route('exports.download', ['type' => PendingCaseStudiesExport::KEY, 'governorate_id' => $alphaGov->id]));

    expect(array_slice(pendingSheetRows($response->streamedContent()), 1))->toHaveCount(2);
});

it('validates the filters', function () {
    $this->actingAs(pendingExporter('disbursements.view', 'case_studies.export'))
        ->getJson(route('exports.download', ['type' => PendingCaseStudiesExport::KEY, 'governorate_id' => '0']))
        ->assertStatus(422)->assertJsonValidationErrors('governorate_id');
});

it('audits the export with the filter keys only', function () {
    $governorate = Governorate::factory()->create();
    CaseStudy::factory()->create(['governorate_id' => $governorate->id]);

    $this->actingAs(pendingExporter('disbursements.view', 'case_studies.export'))
        ->get(route('exports.download', ['type' => PendingCaseStudiesExport::KEY, 'governorate_id' => $governorate->id]))
        ->streamedContent();

    $entry = Activity::query()->where('log_name', 'export')->sole();
    expect($entry->properties['type'])->toBe(PendingCaseStudiesExport::KEY)
        ->and($entry->properties['rows'])->toBe(1)
        ->and($entry->properties['filter_keys'])->toBe(['governorate_id']);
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

it('writes the governorate, sector, region and task of each study, the study own task before the person task', function () {
    $home = Governorate::factory()->create();
    $sector = Sector::factory()->create(['governorate_id' => $home->id]);
    $region = Region::factory()->create(['sector_id' => $sector->id]);
    $task = OrgTask::factory()->create();
    $person = Person::factory()->create(['governorate_id' => $home->id, 'sector_id' => $sector->id, 'region_id' => $region->id, 'org_task_id' => $task->id]);
    CaseStudy::factory()->create(['created_at' => now()->subDays(3), 'person_id' => $person->id, 'task_title' => 'مهمة الدراسة']);
    CaseStudy::factory()->create(['created_at' => now()->subDays(2), 'person_id' => $person->id]);
    CaseStudy::factory()->create(['created_at' => now()->subDay()]);

    $response = $this->actingAs(pendingExporter('disbursements.view', 'case_studies.export'))
        ->get(route('exports.download', ['type' => PendingCaseStudiesExport::KEY]));
    $all = pendingSheetRows($response->streamedContent());
    $rows = array_slice($all, 1);

    expect(array_slice($all[0], 3, 4))->toBe(['المحافظة', 'القاطع', 'المنطقة', 'المهمة'])
        ->and(array_slice($rows[0], 3, 4))->toBe([$home->name, $sector->name, $region->name, 'مهمة الدراسة'])
        ->and(array_slice($rows[1], 3, 4))->toBe([$home->name, $sector->name, $region->name, $task->name])
        ->and(array_slice($rows[2], 3, 4))->toBe(['', '', '', '']);
});
