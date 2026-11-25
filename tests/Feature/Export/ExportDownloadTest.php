<?php

use App\Models\DataReview;
use App\Models\Governorate;
use App\Models\Person;
use App\Models\User;
use App\Services\Export\ExportConcurrencyGuard;
use App\Services\Export\ExportRegistry;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\FakeExportDefinition;
use Tests\Support\StorageSnapshot;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    RateLimiter::clear('export');
    app(ExportRegistry::class)->add(new FakeExportDefinition);
});

/** @return list<list<mixed>> every row of the first sheet, the blank spacer line is dropped by the reader */
function engineRows(string $xlsx): array
{
    $path = tempnam(sys_get_temp_dir(), 'eng');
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

function engineSheetXml(string $xlsx): string
{
    $path = tempnam(sys_get_temp_dir(), 'eng');
    file_put_contents($path, $xlsx);
    $zip = new ZipArchive;
    $zip->open($path);
    $xml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    unlink($path);

    return $xml;
}

function exporterWith(string $permission): User
{
    return tap(User::factory()->create())->givePermissionTo($permission);
}

/** Each registered table: its type, its permission, a seeder of 3 matching rows and the query that selects them. */
dataset('export types', [
    'persons' => ['persons', 'persons.export', function () {
        $governorate = Governorate::factory()->create();
        Person::factory()->count(3)->create(['governorate_id' => $governorate->id]);
        Person::factory()->count(2)->create();

        return ['governorate_id' => $governorate->id];
    }, 3],
    'audit log' => ['activity_log', 'audit.view', function () {
        return [];
    }, null],
    'data reviews' => ['data_reviews', 'data_review.manage', function () {
        DataReview::factory()->count(3)->create();

        return [];
    }, 3],
]);

it('streams an xlsx whose row count equals the filtered count, with an RTL sheet and the unified header', function (string $type, string $permission, Closure $seed, ?int $expected) {
    $user = exporterWith($permission);
    $query = $seed();
    $expected ??= Activity::query()->count();

    $response = $this->actingAs($user)->get(route('exports.download', ['type' => $type, ...$query]));
    $content = $response->streamedContent();
    $rows = engineRows($content);

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('spreadsheetml')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(engineSheetXml($content))->toContain('rightToLeft')
        ->and($rows[1][0])->toContain(__('export.filters'))
        ->and($rows[2][0])->toContain($user->name)
        ->and(array_slice($rows, 5))->toHaveCount($expected);
})->with('export types');

it('answers 403 to a user without the permission of the type', function (string $type) {
    $this->actingAs(User::factory()->create())->get(route('exports.download', ['type' => $type]))->assertForbidden();
})->with(['persons', 'activity_log', 'data_reviews', FakeExportDefinition::KEY]);

it('answers 403 for the pdf format too', function () {
    $this->actingAs(User::factory()->create())->get(route('exports.download', ['type' => FakeExportDefinition::KEY, 'format' => 'pdf']))->assertForbidden();
});

it('answers 404 for an unknown type and sends a guest to the login page', function () {
    $this->get(route('exports.download', ['type' => 'persons']))->assertRedirect(route('login'));
    $this->actingAs(exporterWith('persons.export'))->get('/exports/nothing')->assertNotFound();
});

it('validates the filters with the rules of the definition and the format', function () {
    $user = exporterWith('persons.export');

    $this->actingAs($user)->getJson(route('exports.download', ['type' => 'persons', 'gender' => 'nope']))->assertStatus(422)->assertJsonValidationErrors('gender');
    $this->actingAs($user)->getJson(route('exports.download', ['type' => 'persons', 'format' => 'csv']))->assertStatus(422)->assertJsonValidationErrors('format');
});

it('refuses a persons export with no search and no filter', function () {
    $this->actingAs(exporterWith('persons.export'))->getJson(route('exports.download', ['type' => 'persons']))->assertStatus(422)->assertJsonValidationErrors('q');
});

it('refuses the pdf of a table that has none', function () {
    $this->actingAs(exporterWith('persons.export'))
        ->getJson(route('exports.download', ['type' => 'persons', 'format' => 'pdf', 'governorate_id' => 1]))
        ->assertStatus(422)->assertJsonValidationErrors('format');
});

it('logs the type, format, columns, row count and filter keys, and the length of free text only', function () {
    $user = exporterWith('reports.export');

    $this->actingAs($user)->get(route('exports.download', ['type' => FakeExportDefinition::KEY, 'q' => 'سامر']))->streamedContent();

    $entry = Activity::query()->where('log_name', 'export')->sole();
    expect($entry->properties['type'])->toBe(FakeExportDefinition::KEY)
        ->and($entry->properties['format'])->toBe('xlsx')
        ->and($entry->properties['columns'])->toBe(['name', 'amount', 'currency'])
        ->and($entry->properties['rows'])->toBe(3)
        ->and($entry->properties['filter_keys'])->toBe(['q'])
        ->and($entry->properties['text_lengths'])->toBe(['q' => 4])
        ->and(json_encode($entry->properties, JSON_UNESCAPED_UNICODE))->not->toContain('سامر');
});

it('refuses a second concurrent export of the same user with a 429 and audits the refusal', function () {
    $user = exporterWith('reports.export');
    $lease = app(ExportConcurrencyGuard::class)->lease($user->id);

    $this->actingAs($user)->get(route('exports.download', ['type' => FakeExportDefinition::KEY]))->assertStatus(429)->assertSee('لديك تصدير قيد التنفيذ');
    $lease->release();

    $entry = Activity::query()->where('log_name', 'export')->sole();
    expect($entry->properties['refused'])->toBe('user_busy')->and($entry->properties['rows'])->toBe(0);
});

it('refuses the fourth export of the system', function () {
    $guard = app(ExportConcurrencyGuard::class);
    $leases = array_map(fn (int $id) => $guard->lease($id), [9001, 9002, 9003]);

    $this->actingAs(exporterWith('reports.export'))->get(route('exports.download', ['type' => FakeExportDefinition::KEY]))->assertStatus(429)->assertSee('حاول بعد قليل');
    array_map(fn ($lease) => $lease->release(), $leases);
});

it('is limited to ten exports an hour per user', function () {
    $user = exporterWith('reports.export');

    foreach (range(1, 10) as $_) {
        $this->actingAs($user)->get(route('exports.download', ['type' => FakeExportDefinition::KEY]))->streamedContent();
    }

    $this->actingAs($user)->get(route('exports.download', ['type' => FakeExportDefinition::KEY]))->assertStatus(429);
});

it('writes nothing under storage', function () {
    $before = StorageSnapshot::files();

    $this->actingAs(exporterWith('reports.export'))->get(route('exports.download', ['type' => FakeExportDefinition::KEY]))->streamedContent();
    $this->actingAs(exporterWith('reports.export'))->get(route('exports.download', ['type' => FakeExportDefinition::KEY, 'format' => 'pdf']))->streamedContent();

    expect(StorageSnapshot::files())->toBe($before);
});
