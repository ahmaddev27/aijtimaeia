<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Models\User;
use App\Services\Audit\AuditFilters;
use App\Services\Audit\AuditLogger;
use App\Services\Audit\AuditLogService;
use App\Services\Export\ExportConcurrencyGuard;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/**
 * @return list<string>
 */
function storageFiles(): array
{
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(storage_path(), FilesystemIterator::SKIP_DOTS)) as $file) {
        // Logs and compiled views change on their own; an export would add a new file somewhere else.
        if (! preg_match('#[\\\\/](logs|views)[\\\\/]#', $file->getPathname())) {
            $files[] = $file->getPathname();
        }
    }

    return $files;
}

/**
 * @return list<list<mixed>>
 */
function readSheet(string $path): array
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

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->viewer = User::factory()->create()->givePermissionTo('audit.view');
    $subject = User::factory()->create();
    foreach (range(1, 3) as $i) {
        app(AuditLogger::class)->event(AuditLogName::User, AuditEvent::Deactivated, $subject);
    }
    app(AuditLogger::class)->event(AuditLogName::Settings, AuditEvent::Updated);
});

it('streams an xlsx whose row count equals the filtered count and writes nothing to storage', function () {
    $before = storageFiles();

    $response = test()->actingAs($this->viewer)->get(route('audit.export', ['log_name' => 'user']));
    $content = $response->streamedContent();
    $response->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('spreadsheetml')
        ->and($response->headers->get('Content-Disposition'))->toContain('.xlsx')
        ->and(substr($content, 0, 2))->toBe('PK')
        ->and(storageFiles())->toBe($before);

    $path = tempnam(sys_get_temp_dir(), 'audit');
    file_put_contents($path, $content);
    $rows = readSheet($path);
    unlink($path);

    // 4 header lines (the blank spacer is dropped by readers), the column headings, then one row per matching entry.
    expect($rows)->toHaveCount(5 + 3)
        ->and($rows[0][0])->toContain('سجل التدقيق')
        ->and($rows[1][0])->toContain('الفلاتر')
        ->and($rows[2][0])->toContain($this->viewer->name);
});

it('marks the sheet right to left', function () {
    $path = tempnam(sys_get_temp_dir(), 'audit');
    app(AuditLogService::class)->export(AuditFilters::fromInput([]), 'مصدّر', $path);

    $zip = new ZipArchive;
    $zip->open($path);
    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    unlink($path);

    expect($sheetXml)->toMatch('/rightToLeft="(1|true)"/');
});

it('logs the export itself with filter keys only', function () {
    test()->actingAs($this->viewer)->get(route('audit.export', ['log_name' => 'user']))->streamedContent();

    $entry = Activity::query()->where('log_name', 'export')->sole();
    expect($entry->properties['filter_keys'])->toContain('log_name')
        ->and($entry->properties['rows'])->toBe(3)
        ->and(json_encode($entry->properties))->not->toContain('"user"');
});

it('keeps the sheet and the logged rows equal to the filtered count when unfiltered or filtered by export', function (array $input, ?string $logName) {
    app(AuditLogger::class)->exported('persons', ['q' => 1], 5);
    $expectedRows = Activity::query()->when($logName, fn ($q) => $q->where('log_name', $logName))->count();
    $path = tempnam(sys_get_temp_dir(), 'audit');

    $written = app(AuditLogService::class)->export(AuditFilters::fromInput($input), 'مصدّر', $path);
    $rows = readSheet($path);
    unlink($path);

    $entry = Activity::query()->where('log_name', 'export')->latest('id')->first();
    expect($written)->toBe($expectedRows)
        ->and($rows)->toHaveCount(5 + $expectedRows)
        ->and($entry->properties['rows'])->toBe($expectedRows);
})->with([
    'no filter' => [[], null],
    'export log' => [['log_name' => 'export'], 'export'],
]);

it('refuses a second audit export of the same user with 429 and logs the refusal', function () {
    $lease = app(ExportConcurrencyGuard::class)->lease($this->viewer->id);

    test()->actingAs($this->viewer)->get(route('audit.export', ['log_name' => 'user']))
        ->assertStatus(429)
        ->assertSee('لديك تصدير قيد التنفيذ');
    $lease->release();

    $entry = Activity::query()->where('log_name', 'export')->sole();
    expect($entry->properties['refused'])->toBe('user_busy')
        ->and($entry->properties['rows'])->toBe(0)
        ->and($entry->properties['filter_keys'])->toContain('log_name');
});

it('frees the export lease once the audit export finished', function () {
    test()->actingAs($this->viewer)->get(route('audit.export'))->streamedContent();

    expect(app(ExportConcurrencyGuard::class)->run($this->viewer->id, fn () => 'free'))->toBe('free');
});

it('answers 429 after ten audit exports in an hour', function () {
    foreach (range(1, 10) as $_) {
        test()->actingAs($this->viewer)->get(route('audit.export'))->streamedContent();
    }

    test()->actingAs($this->viewer)->get(route('audit.export'))->assertStatus(429);
});

it('keeps the free-text length in a refused audit export entry', function () {
    app(AuditLogger::class)->exportRefused('audit', ['q' => 'abcd', 'log_name' => 'user'], 'user_busy');

    $entry = Activity::query()->where('log_name', 'export')->sole();
    expect($entry->properties['text_lengths'])->toBe(['q' => 4, 'log_name' => 4])
        ->and($entry->properties['rows'])->toBe(0);
});
