<?php

/*
 * Test-only entry point of the outgoing-number concurrency test. It is not an artisan command and not a route:
 * the test starts many copies of it with Process::pool(), each one saving studies the way the real save does.
 *
 * Usage: php reserve_outgoing_numbers.php <person id> <how many> <letter moment>
 * Prints one reserved number per line. The database comes from the DB_DATABASE the test passes in.
 */

use App\Models\CaseStudy;
use App\Services\OutgoingNumberService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../../vendor/autoload.php';

$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! str_contains((string) config('database.connections.mysql.database'), '_testing')) {
    fwrite(STDERR, "refusing to run outside a testing database\n");
    exit(2);
}

[, $personId, $count, $moment] = $argv;
$service = $app->make(OutgoingNumberService::class);

for ($i = 0; $i < (int) $count; $i++) {
    $number = DB::transaction(function () use ($service, $personId, $moment) {
        $reserved = $service->next(CarbonImmutable::parse($moment, 'UTC'));
        CaseStudy::factory()->create([
            'person_id' => (int) $personId,
            'outgoing_number' => $reserved->number,
            'outgoing_year' => $reserved->year,
        ]);

        return $reserved->number;
    }, 5); // like the real save: the very first reservation of a year can deadlock once, then retries
    echo $number, "\n";
}
