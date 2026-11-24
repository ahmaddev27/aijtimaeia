<?php

use App\Models\CaseStudy;
use App\Models\DocumentSequence;
use App\Models\Person;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Tests\Support\CommittedData;

// Separate processes need committed rows, so this suite cannot run inside a rolled-back transaction.
uses(DatabaseTruncation::class);

const WORKERS = 20;
const NUMBERS_PER_WORKER = 50;

beforeEach(fn () => CommittedData::track());

afterAll(fn () => CommittedData::purge());

it('hands out 1000 unique consecutive numbers to 20 parallel processes', function () {
    $personId = Person::factory()->create()->id;
    $script = base_path('tests/Support/Scripts/reserve_outgoing_numbers.php');
    $environment = ['APP_ENV' => 'testing', 'DB_DATABASE' => DB::connection()->getDatabaseName(), 'CACHE_STORE' => 'array'];

    $results = Process::pool(function (Pool $pool) use ($script, $personId, $environment) {
        for ($worker = 1; $worker <= WORKERS; $worker++) {
            $pool->as("worker-{$worker}")->path(base_path())->timeout(300)->env($environment)->command([PHP_BINARY, $script, $personId, NUMBERS_PER_WORKER, '2026-06-15 10:00:00']);
        }
    })->start()->wait();

    $failures = collect($results)->reject(fn (ProcessResult $result) => $result->successful());
    expect($failures->map(fn (ProcessResult $result) => $result->errorOutput())->all())->toBe([]);

    $total = WORKERS * NUMBERS_PER_WORKER;
    $printed = collect($results)->flatMap(fn (ProcessResult $result) => array_map('intval', array_filter(explode("\n", $result->output()))))->sort()->values();

    expect($printed->all())->toBe(range(1, $total))
        ->and(CaseStudy::query()->where('outgoing_year', 2026)->count())->toBe($total)
        ->and(CaseStudy::query()->distinct()->count('outgoing_number'))->toBe($total)
        ->and(DocumentSequence::query()->where('year', 2026)->value('last_number'))->toBe($total);
});
