<?php

use App\Models\Person;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ImportFixtures\FakeWorkbookFactory;

uses(RefreshDatabase::class);

/**
 * IMPORT_BIG_ROWS=100000 runs the acceptance size locally (under 10 minutes, within --memory=512M);
 * CI uses a smaller default.
 */
it('imports a large fake file within the time and memory budget', function () {
    config(['cache.default' => 'array']);
    $rows = (int) (getenv('IMPORT_BIG_ROWS') ?: 3000);
    $factory = new FakeWorkbookFactory;
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'import-big-'.bin2hex(random_bytes(5));
    mkdir($dir, 0700, true);

    try {
        copy($factory->bigWorkbook($rows), $dir.DIRECTORY_SEPARATOR.'main.xlsx');
        copy($factory->allowanceWorkbook(2), $dir.DIRECTORY_SEPARATOR.'allowance.xlsx');
        copy($factory->leadershipWorkbook(1), $dir.DIRECTORY_SEPARATOR.'leadership.xlsx');
        gc_collect_cycles();
        memory_reset_peak_usage();
        $started = microtime(true);

        $code = Artisan::call('persons:import', ['--path' => $dir, '--main' => 'main.xlsx', '--allowance' => 'allowance.xlsx', '--leadership' => 'leadership.xlsx', '--memory' => '512M', '--format' => 'json']);
        $peakMb = memory_get_peak_usage(true) / 1048576;
        fwrite(STDERR, sprintf("\n[import-scale] rows=%d peak_mb=%.1f seconds=%.1f\n", $rows, $peakMb, microtime(true) - $started));

        expect($code)->toBe(0)->and(Person::query()->count())->toBeGreaterThanOrEqual($rows)->and($peakMb)->toBeLessThan(512)
            ->and(microtime(true) - $started)->toBeLessThan(600);
    } finally {
        $factory->cleanup();
        array_map(unlink(...), glob($dir.DIRECTORY_SEPARATOR.'*') ?: []);
        rmdir($dir);
    }
});
