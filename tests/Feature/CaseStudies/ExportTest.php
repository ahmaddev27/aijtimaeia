<?php

use App\Enums\Currency;
use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Models\OrgTask;
use App\Models\Person;
use App\Models\Region;
use App\Models\Sector;
use App\Models\User;
use App\Services\CaseStudies\CaseStudyListFilters;
use App\Services\Export\Definitions\CaseStudiesExport;
use App\Services\Export\ExportConcurrencyGuard;
use App\Services\Export\ExportFormat;
use App\Services\Export\ExportManager;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(fn () => app(LookupMapCache::class)->forgetAll());

function studyExporter(): User
{
    Permission::findOrCreate('case_studies.export', 'web');

    return User::factory()->create()->givePermissionTo('case_studies.export');
}

/**
 * @return list<list<mixed>>
 */
function caseStudySheetRows(string $path): array
{
    $reader = new Reader;
    $reader->open($path);
    $rows = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
    }
    $reader->close();

    return $rows;
}

it('exports the filtered studies with amount and currency in separate columns', function () {
    $person = Person::factory()->create(['full_name' => 'اسم تجريبي للتصدير']);
    CaseStudy::factory()->create(['person_id' => $person->id, 'amount' => 150, 'currency' => Currency::Usd]);
    CaseStudy::factory()->create(['person_id' => $person->id, 'amount' => 400, 'currency' => Currency::Ils]);
    CaseStudy::factory()->rejected()->create(['amount' => 100, 'currency' => Currency::Ils]);

    $path = tempnam(sys_get_temp_dir(), 'cs');
    $definition = app(CaseStudiesExport::class);
    $criteria = $definition->forFilters(new CaseStudyListFilters(currency: Currency::Ils));
    $count = app(ExportManager::class)->write($definition, ExportFormat::Xlsx, $criteria, $path);
    $rows = caseStudySheetRows($path);
    unlink($path);

    $columns = array_values(__('case_studies.columns'));
    $data = array_slice($rows, 1);

    expect($count)->toBe(2)
        ->and($rows[0])->toBe($columns)
        ->and($data)->toHaveCount(2)
        ->and(array_unique(array_column($data, 8)))->toBe([Currency::Ils->label()])
        ->and(collect($data)->pluck(7)->map(fn ($amount) => (float) $amount)->sort()->values()->all())->toBe([100.0, 400.0]);
});

it('streams through the route, sends no-store and logs filter keys only', function () {
    CaseStudy::factory()->count(2)->create();
    $user = studyExporter();

    $response = $this->actingAs($user)->get(route('case-studies.export', ['status' => 'pending']));
    $content = $response->streamedContent();

    $response->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    expect($response->headers->get('Content-Type'))->toContain('spreadsheetml')
        ->and(substr($content, 0, 2))->toBe('PK');

    $entry = Activity::query()->where('log_name', 'export')->latest('id')->first();
    expect($entry->properties['table'])->toBe('case_studies')
        ->and($entry->properties['filter_keys'])->toBe(['status'])
        ->and($entry->properties['rows'])->toBe(2)
        ->and(json_encode($entry->properties))->not->toContain('pending');
});

it('refuses a second export of the same user while the first holds the lock', function () {
    $user = studyExporter();
    $lease = app(ExportConcurrencyGuard::class)->lease($user->id);

    $this->actingAs($user)->get(route('case-studies.export'))->assertStatus(429);

    $lease->release();
    $this->actingAs($user)->get(route('case-studies.export'))->assertOk();
});

it('refuses a user without case_studies.export', function () {
    Permission::findOrCreate('case_studies.view', 'web');
    $user = User::factory()->create()->givePermissionTo('case_studies.view');

    $this->actingAs($user)->get(route('case-studies.export'))->assertForbidden();
});

it('exports the sender column last, empty for a study without a sender', function () {
    CaseStudy::factory()->create(['sender_type' => 'other', 'sender_name' => 'جهة التصدير التجريبية']);
    CaseStudy::factory()->create();

    $path = tempnam(sys_get_temp_dir(), 'cs');
    $definition = app(CaseStudiesExport::class);
    app(ExportManager::class)->write($definition, ExportFormat::Xlsx, $definition->forFilters(new CaseStudyListFilters), $path);
    $rows = caseStudySheetRows($path);
    unlink($path);

    $filled = collect(array_slice($rows, 1))->pluck(12)->filter()->values()->all();

    expect($rows[0][12])->toBe('الجهة المرسلة')
        ->and($filled)->toBe(['جهة التصدير التجريبية']);
});

it('writes the governorate, sector, region and task after the name, the study own task before the person task', function () {
    $home = Governorate::factory()->create();
    $sector = Sector::factory()->create(['governorate_id' => $home->id]);
    $region = Region::factory()->create(['sector_id' => $sector->id]);
    $task = OrgTask::factory()->create();
    $person = Person::factory()->create(['governorate_id' => $home->id, 'sector_id' => $sector->id, 'region_id' => $region->id, 'org_task_id' => $task->id]);
    $bare = Person::factory()->create();
    CaseStudy::factory()->create(['person_id' => $person->id, 'sender_name' => 'with-own-task', 'task_title' => 'مهمة الدراسة']);
    CaseStudy::factory()->create(['person_id' => $person->id, 'sender_name' => 'person-task']);
    CaseStudy::factory()->create(['person_id' => $bare->id, 'sender_name' => 'bare']);

    $path = tempnam(sys_get_temp_dir(), 'cs');
    $definition = app(CaseStudiesExport::class);
    app(ExportManager::class)->write($definition, ExportFormat::Xlsx, $definition->forFilters(new CaseStudyListFilters), $path);
    $rows = collect(array_slice(caseStudySheetRows($path), 1))->keyBy(12);
    $heading = caseStudySheetRows($path)[0];
    unlink($path);

    expect(array_slice($heading, 2, 5))->toBe(['الاسم', 'المحافظة', 'القاطع', 'المنطقة', 'المهمة'])
        ->and(array_slice($rows['with-own-task'], 3, 4))->toBe([$home->name, $sector->name, $region->name, 'مهمة الدراسة'])
        ->and(array_slice($rows['person-task'], 3, 4))->toBe([$home->name, $sector->name, $region->name, $task->name])
        ->and(array_slice($rows['bare'], 3, 4))->toBe([null, null, null, null]);
});
