<?php

use App\Models\CaseStudy;
use App\Services\DisbursementService;
use Database\Seeders\PerformanceSeeder;
use Illuminate\Support\Facades\DB;

// NFR-PERF-01 / FR-APR-01: finding a study by outgoing number takes under 50 ms. Not in the default suite: run it by hand on
// an empty test database that holds the PerformanceSeeder data.
const LOOKUP_BUDGET_MS = 50;

beforeEach(function () {
    if (DB::table('case_studies')->count() === 0) {
        (new PerformanceSeeder)->run();
    }
});

it('finds a study by number and year in under 50 ms', function () {
    $service = app(DisbursementService::class);
    $targets = CaseStudy::query()->inRandomOrder()->limit(30)->get(['outgoing_number', 'outgoing_year']);
    $service->findByOutgoingNumber($targets->first()->outgoing_number.'/'.$targets->first()->outgoing_year); // warms the connection

    $samples = [];
    foreach ($targets as $target) {
        $started = hrtime(true);
        $found = $service->findByOutgoingNumber($target->outgoing_number.'/'.$target->outgoing_year);
        $samples[] = (hrtime(true) - $started) / 1e6;
        expect($found)->not->toBeNull();
    }
    sort($samples);
    $p95 = $samples[(int) ceil(0.95 * count($samples)) - 1];
    fwrite(STDERR, sprintf("outgoing number lookup p95 %.1f ms\n", $p95));

    expect($p95)->toBeLessThan(LOOKUP_BUDGET_MS);
});
