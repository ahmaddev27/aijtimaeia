<?php

use App\Enums\IdStatus;
use App\Services\Export\PersonExportColumns;
use App\Services\Export\PersonExportService;
use App\Services\Lookups\LookupMapCache;
use App\Services\Search\PersonSearchCriteria;
use App\Services\Search\PersonSearchFilters;
use App\Services\Search\SearchQuery;
use Database\Seeders\PerformanceSeeder;
use Illuminate\Support\Facades\DB;

// FR-EXP-01 and NFR-PERF-05. Not in a default suite: run it by hand on an empty test database.
//   DB_DATABASE=aijtimaeia_testing_30 php artisan migrate:fresh && DB_DATABASE=aijtimaeia_testing_30 vendor/bin/pest --group=perf tests/Perf/PersonExportPerfTest.php
const EXPORT_BUDGET_SECONDS = 60;
const EXPORT_MEMORY_BUDGET_MB = 128;

it('exports 100K rows in under 60 s with a peak memory under 128 MB', function () {
    if (DB::table('persons')->count() === 0) {
        (new PerformanceSeeder)->run();
    }
    $filters = new PersonSearchFilters(idStatus: IdStatus::Valid);
    $expected = DB::table('persons')->where('id_status', IdStatus::Valid->value)->count();
    $columns = PersonExportColumns::for(null, app(LookupMapCache::class));
    $output = tempnam(sys_get_temp_dir(), 'pexp');

    memory_reset_peak_usage();
    $started = hrtime(true);
    $rows = app(PersonExportService::class)->stream(new PersonSearchCriteria(SearchQuery::none(), $filters), $columns, 'x', $output);
    $seconds = (hrtime(true) - $started) / 1e9;
    $peakMb = memory_get_peak_usage(true) / 1048576;
    unlink($output);

    fwrite(STDERR, sprintf("\n[perf] export of %d rows: %.1f s, peak memory %.1f MB\n", $rows, $seconds, $peakMb));

    expect($rows)->toBe($expected)->and($seconds)->toBeLessThan(EXPORT_BUDGET_SECONDS)->and($peakMb)->toBeLessThan(EXPORT_MEMORY_BUDGET_MB);
})->group('perf');
