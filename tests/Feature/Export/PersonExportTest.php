<?php

use App\Models\Governorate;
use App\Models\OrgTask;
use App\Models\Person;
use App\Models\Sector;
use App\Models\User;
use App\Repositories\Contracts\PersonSearchRepository;
use App\Services\Export\ExportConcurrencyGuard;
use App\Services\Export\PersonExportColumns;
use App\Services\Export\PersonExportService;
use App\Services\Lookups\LookupMapCache;
use App\Services\Search\PersonColumns;
use App\Services\Search\PersonSearchCriteria;
use App\Services\Search\PersonSearchFilters;
use App\Services\Search\SearchQuery;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->exporter = tap(User::factory()->create())->givePermissionTo('persons.export');
    $this->governorate = Governorate::factory()->create(['name' => 'السهل']);
    app(LookupMapCache::class)->forgetAll();
    RateLimiter::clear('export');
});

function exportCriteria(int $governorateId): PersonSearchCriteria
{
    return new PersonSearchCriteria(SearchQuery::none(), new PersonSearchFilters(governorateId: $governorateId));
}

/** @return list<list<mixed>> every row of the first sheet */
function sheetRows(string $xlsx): array
{
    $path = tempnam(sys_get_temp_dir(), 'pex');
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

/** @return list<list<mixed>> the data rows, below the column headings */
function dataRows(string $xlsx): array
{
    return array_slice(sheetRows($xlsx), 1);
}

function exportRequest(User $user, array $query = []): TestResponse
{
    return test()->actingAs($user)->get(route('persons.export', ['governorate_id' => test()->governorate->id, ...$query]));
}

it('exports every match, in id order, with as many rows as the search total', function () {
    $people = Person::factory()->count(5)->create(['governorate_id' => $this->governorate->id]);
    Person::factory()->count(2)->create();

    $response = exportRequest($this->exporter)->assertOk();
    $rows = dataRows($response->streamedContent());

    expect($rows)->toHaveCount(5)
        ->and(array_column($rows, 0))->toBe($people->sortBy('id')->pluck('full_name')->values()->all())
        ->and($response->headers->get('Content-Type'))->toContain('spreadsheetml');
});

it('walks the matches by id in batches without an offset', function () {
    $people = Person::factory()->count(5)->create(['governorate_id' => $this->governorate->id]);
    $repository = app(PersonSearchRepository::class);
    $criteria = exportCriteria($this->governorate->id);

    $first = $repository->exportBatch($criteria, 0, 2);
    $second = $repository->exportBatch($criteria, $first[1]->id, 2);
    $last = $repository->exportBatch($criteria, $second[1]->id, 2);

    expect(array_map(fn (Person $p) => $p->id, [...$first, ...$second, ...$last]))
        ->toBe($people->pluck('id')->sort()->values()->all());
});

it('writes a right-to-left sheet with the id and phone as text and the lookup names', function () {
    $person = Person::factory()->create([
        'governorate_id' => $this->governorate->id, 'national_id' => '012345678', 'phone_primary' => '0591234567', // @fake-pii
    ]);
    $xlsx = exportRequest($this->exporter)->streamedContent();

    $path = tempnam(sys_get_temp_dir(), 'pex');
    file_put_contents($path, $xlsx);
    $zip = new ZipArchive;
    $zip->open($path);
    $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    unlink($path);

    expect($sheet)->toContain('rightToLeft="true"')
        ->and(dataRows($xlsx)[0])->toContain($person->full_name)->toContain('012345678')->toContain('0591234567')->toContain('السهل');  // @fake-pii
});

it('exports the visible columns of the user and always the name first', function () {
    $this->exporter->forceFill(['ui_preferences' => ['person_columns' => ['gender', 'national_id', 'bogus']]])->save();
    Person::factory()->create(['governorate_id' => $this->governorate->id]);

    $rows = sheetRows(exportRequest($this->exporter)->streamedContent());

    expect($rows[0])->toBe(['الاسم', 'رقم الهوية', 'الجنس', 'المحافظة', 'القاطع', 'المنطقة', 'المهمة']);
});

it('always writes the governorate, sector, region and task, with empty cells for a person without them', function () {
    $this->exporter->forceFill(['ui_preferences' => ['person_columns' => ['national_id']]])->save();
    $sector = Sector::factory()->create(['governorate_id' => $this->governorate->id]);
    $task = OrgTask::factory()->create();
    Person::factory()->create(['full_name' => 'أول', 'governorate_id' => $this->governorate->id, 'sector_id' => $sector->id, 'org_task_id' => $task->id]);
    Person::factory()->create(['full_name' => 'ثان', 'governorate_id' => $this->governorate->id]);

    $rows = sheetRows(exportRequest($this->exporter)->streamedContent());

    expect($rows[0])->toBe(['الاسم', 'رقم الهوية', 'المحافظة', 'القاطع', 'المنطقة', 'المهمة'])
        ->and(array_slice($rows[1], 2))->toBe(['السهل', $sector->name, null, $task->name])
        ->and(array_slice($rows[2], 2))->toBe(['السهل', null, null, null]);
});

it('keeps the id and phone columns as text columns', function () {
    $columns = PersonExportColumns::for(null, app(LookupMapCache::class));

    expect($columns->keys)->toBe(PersonColumns::DEFAULTS)
        ->and($columns->textColumns())->toBe([1, 2]);
});

it('creates no file under storage', function () {
    Person::factory()->count(3)->create(['governorate_id' => $this->governorate->id]);
    $snapshot = fn (): array => collect(File::allFiles(storage_path()))
        ->reject(fn ($file) => preg_match('#[\\\\/](logs|views)[\\\\/]#', $file->getPathname()))
        ->map(fn ($file) => $file->getPathname())->sort()->values()->all();
    $before = $snapshot();

    exportRequest($this->exporter)->streamedContent();

    expect($snapshot())->toBe($before);
});

it('rejects an export with no search text and no filter', function () {
    $this->actingAs($this->exporter)->get(route('persons.export'))->assertSessionHasErrors('q');
});

it('answers 403 without the persons.export permission', function () {
    $viewer = tap(User::factory()->create())->givePermissionTo('persons.view');

    exportRequest($viewer)->assertForbidden();
});

it('answers 429 after ten exports in an hour', function () {
    foreach (range(1, 10) as $_) {
        exportRequest($this->exporter)->streamedContent();
    }

    exportRequest($this->exporter)->assertStatus(429);
});

it('refuses a second export of the same user and logs the refusal', function () {
    $lease = app(ExportConcurrencyGuard::class)->lease($this->exporter->id);

    exportRequest($this->exporter)->assertStatus(429)->assertSee('لديك تصدير قيد التنفيذ');
    $lease->release();

    $entry = Activity::query()->where('log_name', 'export')->sole();
    expect($entry->properties['refused'])->toBe('user_busy')
        ->and($entry->properties['rows'])->toBe(0)
        ->and($entry->properties['type'])->toBe('persons');
});

it('refuses the fourth export of the system', function () {
    $guard = app(ExportConcurrencyGuard::class);
    $leases = array_map(fn (int $id) => $guard->lease($id), [9001, 9002, 9003]);

    exportRequest($this->exporter)->assertStatus(429)->assertSee('حاول بعد قليل');
    array_map(fn ($lease) => $lease->release(), $leases);

    expect(Activity::query()->where('log_name', 'export')->sole()->properties['refused'])->toBe('system_busy');
});

it('frees the lock and the slot after the export throws', function () {
    $failing = Mockery::mock(PersonSearchRepository::class);
    $failing->shouldReceive('exportBatch')->andThrow(new RuntimeException('read failed'));
    app()->instance(PersonSearchRepository::class, $failing);

    $stream = app(PersonExportService::class)->prepare(exportCriteria($this->governorate->id), null, $this->exporter->id);

    expect($stream)->toThrow(RuntimeException::class)
        ->and(app(ExportConcurrencyGuard::class)->run($this->exporter->id, fn () => 'free'))->toBe('free');
});

it('logs the type, format, columns, row count and filter keys, and the length of free text only', function () {
    Person::factory()->create(['governorate_id' => $this->governorate->id, 'full_name' => 'سامر خليل', 'search_name' => 'سامر خليل']);

    exportRequest($this->exporter, ['q' => 'سامر'])->streamedContent();

    $entry = Activity::query()->where('log_name', 'export')->sole();
    expect($entry->properties['type'])->toBe('persons')
        ->and($entry->properties['format'])->toBe('xlsx')
        ->and($entry->properties['columns'])->toBe(PersonColumns::DEFAULTS)
        ->and($entry->properties['filter_keys'])->toBe(['q', 'governorate_id'])
        ->and($entry->properties['text_lengths'])->toBe(['q' => 4])
        ->and(json_encode($entry->properties, JSON_UNESCAPED_UNICODE))->not->toContain('سامر');
});
