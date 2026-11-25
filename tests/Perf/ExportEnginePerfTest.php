<?php

use App\Enums\IdStatus;
use App\Models\User;
use App\Services\Export\Definitions\PersonsExport;
use App\Services\Export\ExportActor;
use App\Services\Export\ExportCriteria;
use App\Services\Export\ExportFormat;
use App\Services\Export\ExportManager;
use App\Services\Export\PersonExportColumns;
use App\Services\Lookups\LookupMapCache;
use App\Services\Search\PersonSearchCriteria;
use App\Services\Search\PersonSearchFilters;
use App\Services\Search\SearchQuery;
use Database\Seeders\PerformanceSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeExportDefinition;

// FR-EXP-01, FR-EXP-03, NFR-PERF-05. Not in a default suite: run it by hand on an empty test database.
//   DB_DATABASE=aijtimaeia_testing_40 php artisan migrate:fresh && DB_DATABASE=aijtimaeia_testing_40 vendor/bin/pest --group=perf tests/Perf/ExportEnginePerfTest.php

it('exports 100K rows through the manager in under 60 s with a peak memory under 128 MB', function () {
    if (DB::table('persons')->count() === 0) {
        (new PerformanceSeeder)->run();
    }
    $filters = new PersonSearchFilters(idStatus: IdStatus::Valid);
    $expected = DB::table('persons')->where('id_status', IdStatus::Valid->value)->count();
    $definition = app(PersonsExport::class);
    $criteria = $definition->forSearch(new PersonSearchCriteria(SearchQuery::none(), $filters), PersonExportColumns::for(null, app(LookupMapCache::class)));
    $output = tempnam(sys_get_temp_dir(), 'pexp');

    memory_reset_peak_usage();
    $started = hrtime(true);
    $rows = app(ExportManager::class)->write($definition, ExportFormat::Xlsx, $criteria, 'x', $output);
    $seconds = (hrtime(true) - $started) / 1e9;
    $peakMb = memory_get_peak_usage(true) / 1048576;
    unlink($output);

    fwrite(STDERR, sprintf("\n[perf] manager export of %d rows: %.1f s, peak memory %.1f MB\n", $rows, $seconds, $peakMb));

    expect($rows)->toBe($expected)->and($seconds)->toBeLessThan(60)->and($peakMb)->toBeLessThan(128);
})->group('perf');

it('generates a 1000-row PDF through the manager in under 10 s', function () {
    $output = tempnam(sys_get_temp_dir(), 'ppdf');

    $started = hrtime(true);
    $rows = app(ExportManager::class)->write(new FakeExportDefinition(rowCount: 1000, columnCount: 8), ExportFormat::Pdf, new ExportCriteria, 'x', $output);
    $seconds = (hrtime(true) - $started) / 1e9;
    $bytes = (int) filesize($output);
    unlink($output);

    fwrite(STDERR, sprintf("\n[perf] pdf of %d rows: %.1f s, %d KB\n", $rows, $seconds, intdiv($bytes, 1024)));

    expect($rows)->toBe(1000)->and($seconds)->toBeLessThan(10);
})->group('perf');
