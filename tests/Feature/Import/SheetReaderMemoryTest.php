<?php

use App\Enums\RoleSource;
use App\Services\Import\SheetReader;
use Tests\Support\ImportFixtures\FakeWorkbookFactory;

/**
 * Reads a large fake workbook; the peak is reset and the baseline subtracted so memory retained by earlier tests does not count.
 * IMPORT_BIG_ROWS=100000 runs the full acceptance size locally; CI uses a smaller default.
 */
it('streams a large fake workbook within the memory budget', function () {
    $rows = (int) (getenv('IMPORT_BIG_ROWS') ?: 20000);
    $factory = new FakeWorkbookFactory;

    try {
        $path = $factory->bigWorkbook($rows);
        gc_collect_cycles();
        memory_reset_peak_usage();
        $baselineMb = memory_get_usage(true) / 1048576;
        $started = microtime(true);
        $count = 0;

        foreach (app(SheetReader::class)->read($path, RoleSource::Main) as $row) {
            $count++;
            $last = $row->rowNumber;
        }

        $peakMb = memory_get_peak_usage(true) / 1048576 - $baselineMb;
        fwrite(STDERR, sprintf("\n[import-memory] rows=%d peak_mb=%.1f seconds=%.1f\n", $rows, $peakMb, microtime(true) - $started));

        expect($count)->toBe($rows)
            ->and($last)->toBe($rows + 1)
            ->and($peakMb)->toBeLessThan(128);
    } finally {
        $factory->cleanup();
    }
});
