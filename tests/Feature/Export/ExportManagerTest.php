<?php

use App\Exceptions\ExportLimitReached;
use App\Exceptions\ExportTooLarge;
use App\Models\User;
use App\Services\Export\ExcelStreamWriter;
use App\Services\Export\ExportActor;
use App\Services\Export\ExportConcurrencyGuard;
use App\Services\Export\ExportCriteria;
use App\Services\Export\ExportFormat;
use App\Services\Export\ExportManager;
use App\Services\Export\ExportRegistry;
use App\Services\Export\TableStyle;
use App\Services\Pdf\ReportPdfRenderer;
use App\Services\SettingsService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\FakeExportDefinition;
use Tests\Support\StorageSnapshot;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    RateLimiter::clear('export');
    $this->user = tap(User::factory()->create())->givePermissionTo('reports.export');
    $this->actor = ExportActor::fromUser($this->user);
    $this->manager = app(ExportManager::class);
    $this->criteria = new ExportCriteria;
});

function managerCells(string $xlsx): array
{
    $path = tempnam(sys_get_temp_dir(), 'mgr');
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

it('lists the registered tables', function () {
    expect(app(ExportRegistry::class)->keys())->toBe(['activity_log', 'case_studies', 'case_study_contact_sheet', 'data_reviews', 'persons', 'persons_structure', 'persons_tasks', 'persons_lists', 'persons_quality', 'report_case_studies', 'report_disbursements', 'pending_case_studies', 'data_copy', 'case_study_import_template', 'governorate_case_import_template', 'external_case_batch', 'external_cases', 'intake_tickets', 'intake_ticket_log', 'budget_report', 'sheet_check', 'saved_list', 'structure_check', 'martyrs']);
});

it('releases the lock and the slot after the stream throws', function () {
    $definition = new FakeExportDefinition(onRows: fn () => throw new RuntimeException('source failed'));

    $prepared = $this->manager->prepare($definition, ExportFormat::Xlsx, $this->criteria, $this->actor);

    expect($prepared->stream)->toThrow(RuntimeException::class)
        ->and(app(ExportConcurrencyGuard::class)->run($this->user->id, fn () => 'free'))->toBe('free');
});

it('holds the lock from prepare until the stream ends', function () {
    $prepared = $this->manager->prepare(new FakeExportDefinition, ExportFormat::Xlsx, $this->criteria, $this->actor);

    expect(fn () => $this->manager->prepare(new FakeExportDefinition, ExportFormat::Xlsx, $this->criteria, $this->actor))
        ->toThrow(ExportLimitReached::class);

    ob_start();
    ($prepared->stream)();
    ob_end_clean();

    expect(app(ExportConcurrencyGuard::class)->run($this->user->id, fn () => 'free'))->toBe('free');
});

it('checks the permissions of the definition for a user, and none for a trusted actor', function () {
    $nobody = ExportActor::fromUser(User::factory()->create());

    expect(fn () => $this->manager->prepare(new FakeExportDefinition, ExportFormat::Xlsx, $this->criteria, $nobody))
        ->toThrow(AuthorizationException::class);

    $trusted = ExportActor::trusted($this->user->id, 'x');
    $prepared = $this->manager->prepare(new FakeExportDefinition, ExportFormat::Xlsx, $this->criteria, $trusted);
    ob_start();
    ($prepared->stream)();
    ob_end_clean();

    expect($prepared->fileName)->toEndWith('.xlsx');
});

it('writes the file name from the stem, the time and the format', function () {
    $prepared = $this->manager->prepare(new FakeExportDefinition, ExportFormat::Pdf, $this->criteria, $this->actor);

    expect($prepared->fileName)->toMatch('/^fake-list-\d{8}-\d{6}\.pdf$/')->and($prepared->contentType)->toBe('application/pdf');
    ob_start();
    ($prepared->stream)();
    ob_end_clean();
});

it('refuses a pdf above the row limit before generating, audits it and keeps the lock free', function () {
    config(['letter.max_pdf_rows' => 2]);
    $before = StorageSnapshot::files();

    expect(fn () => $this->manager->prepare(new FakeExportDefinition(rowCount: 3), ExportFormat::Pdf, $this->criteria, $this->actor))
        ->toThrow(ExportTooLarge::class, 'Excel');

    $entry = Activity::query()->where('log_name', 'export')->sole();
    expect($entry->properties['refused'])->toBe('row_limit')
        ->and($entry->properties['rows'])->toBe(0)
        ->and($entry->properties['format'])->toBe('pdf')
        ->and(StorageSnapshot::files())->toBe($before)
        ->and(app(ExportConcurrencyGuard::class)->run($this->user->id, fn () => 'free'))->toBe('free');
});

it('moves the pdf refusal threshold with export.max_pdf_rows', function () {
    $definition = new FakeExportDefinition(rowCount: 3);

    config(['letter.max_pdf_rows' => 3]);
    $allowed = $this->manager->prepare($definition, ExportFormat::Pdf, $this->criteria, $this->actor);
    ob_start();
    ($allowed->stream)();
    ob_end_clean();

    config(['letter.max_pdf_rows' => 2]);
    expect(fn () => $this->manager->prepare($definition, ExportFormat::Pdf, $this->criteria, $this->actor))->toThrow(ExportTooLarge::class);
});

it('moves the pdf refusal threshold with the saved export.max_pdf_rows setting', function () {
    $definition = new FakeExportDefinition(rowCount: 150);

    app(SettingsService::class)->update([SettingsService::MAX_PDF_ROWS => 200], $this->user->id);
    $allowed = $this->manager->prepare($definition, ExportFormat::Pdf, $this->criteria, $this->actor);
    ob_start();
    ($allowed->stream)();
    ob_end_clean();

    app(SettingsService::class)->update([SettingsService::MAX_PDF_ROWS => 100], $this->user->id);
    expect(fn () => $this->manager->prepare($definition, ExportFormat::Pdf, $this->criteria, $this->actor))->toThrow(ExportTooLarge::class);
});

it('defaults the pdf row limit to 1000', function () {
    expect(app(SettingsService::class)->get(SettingsService::MAX_PDF_ROWS))->toBe(1000);
});

it('refuses the pdf of a definition without one', function () {
    expect(fn () => $this->manager->prepare(new FakeExportDefinition(pdf: false), ExportFormat::Pdf, $this->criteria, $this->actor))
        ->toThrow(ValidationException::class);
});

it('writes a pdf with total rows and audits it with the rows written', function () {
    $output = tempnam(sys_get_temp_dir(), 'pdf');

    $rows = $this->manager->write(new FakeExportDefinition(rowCount: 4), ExportFormat::Pdf, $this->criteria, $output);
    $bytes = file_get_contents($output);
    unlink($output);

    $entry = Activity::query()->where('log_name', 'export')->sole();
    expect($rows)->toBe(4)
        ->and(substr($bytes, 0, 5))->toBe('%PDF-')
        ->and($entry->properties['rows'])->toBe(4)
        ->and($entry->properties['format'])->toBe('pdf');
});

it('builds the report html right to left with the title, headings, rows and a total row, and no filter or exporter text', function () {
    $html = app(ReportPdfRenderer::class)->html('قائمة تجريبية', ['الاسم', 'المبلغ', 'العملة'], [['اسم 1', 11, 'USD']], [['الإجمالي', '11', 'USD']]);

    expect($html)->toContain('<html lang="ar" dir="rtl">')
        ->toContain('قائمة تجريبية')->toContain('border="1"')
        ->not->toContain('الفلاتر')->not->toContain('المصدّر')->not->toContain('وقت التصدير')
        ->toContain('<th>المبلغ</th>')->toContain('<th>العملة</th>')
        ->toContain('<td>اسم 1</td>')->toContain('class="total"');
});

it('escapes cell values in the report html', function () {
    $html = app(ReportPdfRenderer::class)->html('x', ['a'], [['<script>alert(1)</script>']]);

    expect($html)->not->toContain('<script>alert')->toContain('&lt;script&gt;');
});

it('turns the page landscape for a wide table', function () {
    $renderer = app(ReportPdfRenderer::class);

    expect($renderer->isLandscape(3))->toBeFalse()->and($renderer->isLandscape(8))->toBeTrue();
});

it('writes a hostile first row as text in the excel sheet', function () {
    $definition = new FakeExportDefinition(firstRow: ['=HYPERLINK("http://x")', '+1', '-2']);
    $output = tempnam(sys_get_temp_dir(), 'xl');

    $this->manager->write($definition, ExportFormat::Xlsx, $this->criteria, $output);
    $rows = managerCells((string) file_get_contents($output));
    unlink($output);

    expect($rows[1])->toBe(['=HYPERLINK("http://x")', '+1', '-2']);
});

it('writes cells that start like a formula as text, never as a formula', function () {
    $output = tempnam(sys_get_temp_dir(), 'xl');
    app(ExcelStreamWriter::class)->write($output, ['أ', 'ب', 'ج', 'د', 'هـ'], ['a', 'b', 'c', 'd', 'e'], [['=1+1', '+SUM(A1)', '-cmd', '@A1', 'عادي']]);

    $zip = new ZipArchive;
    $zip->open($output);
    $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    $rows = managerCells((string) file_get_contents($output));
    unlink($output);

    expect($sheet)->not->toContain('<f>')->not->toContain('<f ')
        ->and($rows[1])->toBe(['=1+1', '+SUM(A1)', '-cmd', '@A1', 'عادي']);
});

it('keeps numbers and ordinary text untouched', function () {
    $output = tempnam(sys_get_temp_dir(), 'xl');
    app(ExcelStreamWriter::class)->write($output, ['أ', 'ب', 'ج'], ['a', 'b', 'c'], [[-5, 'نص - وسط', 'a=b']]);
    $rows = managerCells((string) file_get_contents($output));
    unlink($output);

    expect($rows[1])->toBe([-5, 'نص - وسط', 'a=b']);
});

it('audits an export that breaks halfway with the rows that were written', function () {
    $broken = new class extends ExcelStreamWriter
    {
        public function write(string $output, array $columns, array $columnKeys, iterable $rows, array $textColumns = [], ?TableStyle $style = null, int $totalRows = 0, ?string $sheetName = null): int
        {
            foreach ($rows as $index => $row) {
                if ($index === 2) {
                    throw new RuntimeException('client gone');
                }
            }

            return 0;
        }
    };
    $manager = app()->make(ExportManager::class, ['writer' => $broken]);

    expect(fn () => $manager->write(new FakeExportDefinition(rowCount: 5), ExportFormat::Xlsx, $this->criteria, 'php://memory'))
        ->toThrow(RuntimeException::class);

    $entry = Activity::query()->where('log_name', 'export')->sole();
    expect($entry->properties['rows'])->toBe(3);
});

it('writes no audit entry for an export that broke before any row went out', function () {
    $definition = new FakeExportDefinition(onRows: fn () => throw new RuntimeException('source failed'));

    expect(fn () => $this->manager->write($definition, ExportFormat::Xlsx, $this->criteria, 'php://memory'))
        ->toThrow(RuntimeException::class);

    expect(Activity::query()->where('log_name', 'export')->count())->toBe(0);
});

it('keeps the script running after a client abort while it streams, and audits the finished stream', function () {
    ignore_user_abort(false);

    $prepared = $this->manager->prepare(new FakeExportDefinition(rowCount: 2), ExportFormat::Xlsx, $this->criteria, $this->actor);
    ob_start();
    ($prepared->stream)();
    ob_end_clean();

    expect(ignore_user_abort())->toBe(1)
        ->and(Activity::query()->where('log_name', 'export')->sole()->properties['rows'])->toBe(2);

    ignore_user_abort(false);
});
