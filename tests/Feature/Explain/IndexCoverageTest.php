<?php

use Tests\Support\Explain\ExplainDataset;

// A new index on a covered table must come with an EXPLAIN test that names it, or this fails.
// activity_log (Q14, Q17) is tested by #16 and case_studies by M5-01; neither table exists yet.
it('has an EXPLAIN test naming every index of the covered tables', function () {
    ExplainDataset::ensureSchema();
    $source = '';
    foreach (glob(__DIR__.'/*Test.php') as $file) {
        if ($file !== __FILE__) {
            $source .= file_get_contents($file);
        }
    }

    $untested = [];
    foreach (ExplainDataset::coveredIndexes() as $table => $indexes) {
        foreach ($indexes as $index) {
            if (! str_contains($source, "'{$index}'")) {
                $untested[] = "{$table}.{$index}";
            }
        }
    }

    expect($untested)->toBe([]);
});
