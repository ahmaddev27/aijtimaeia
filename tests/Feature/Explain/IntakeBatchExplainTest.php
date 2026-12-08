<?php

use App\Repositories\Contracts\IntakeTicketBatchRepository;
use App\Repositories\Contracts\IntakeTicketRepository;
use App\Services\Intake\IntakeBatchService;
use App\Services\Intake\IntakeTicketFilters;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

const BATCH_EXPLAIN_MONTHS = 12;
const BATCH_EXPLAIN_PER_MONTH = 5;

beforeEach(function () {
    ExplainDataset::seeded();
    DB::table('intake_tickets')->delete();
    DB::table('intake_ticket_batches')->delete();
    $this->governorates = DB::table('governorates')->pluck('id')->map(fn ($id): int => (int) $id)->all();
    $batches = [];

    foreach ($this->governorates as $governorate) {
        foreach (range(0, BATCH_EXPLAIN_MONTHS - 1) as $month) {
            foreach (range(1, BATCH_EXPLAIN_PER_MONTH) as $n) {
                $batches[] = [
                    'governorate_id' => $governorate, 'period' => CarbonImmutable::parse('2030-01-01')->addMonths($month)->toDateString(),
                    'ticket_count' => 20, 'created_at' => CarbonImmutable::parse('2030-01-01')->addMonths($month)->addHours($n),
                ];
            }
        }
    }

    foreach (array_chunk($batches, 500) as $chunk) {
        DB::table('intake_ticket_batches')->insert($chunk);
    }

    $tickets = [];
    foreach (DB::table('intake_ticket_batches')->limit(10)->get(['id', 'governorate_id', 'period']) as $batch) {
        foreach (range(1, 20) as $n) {
            $hash = hash('sha256', "batch-explain-{$batch->id}-{$n}");
            $tickets[] = [
                'governorate_id' => $batch->governorate_id, 'period' => $batch->period, 'code_hmac' => $hash, 'active_code_hmac' => $hash,
                'code_encrypted' => 'x', 'expires_at' => '2040-01-01 00:00:00', 'status' => 'active', 'batch_id' => $batch->id,
                'created_at' => now(), 'updated_at' => now(),
            ];
        }
    }
    DB::table('intake_tickets')->insert($tickets);
    DB::statement('ANALYZE TABLE intake_ticket_batches');
    DB::statement('ANALYZE TABLE intake_tickets');
});

afterEach(function () {
    DB::table('intake_tickets')->delete();
    DB::table('intake_ticket_batches')->delete();
});

afterAll(fn () => ExplainDataset::purge());

/**
 * Runs the callback and returns the queries it sent to the given table.
 *
 * @return list<array{sql: string, bindings: array<int, mixed>}>
 */
function batchQueries(string $table, Closure $run): array
{
    $queries = [];
    DB::listen(function ($query) use (&$queries, $table): void {
        if (str_contains($query->sql, '`'.$table.'`')) {
            $queries[] = ['sql' => $query->sql, 'bindings' => $query->bindings];
        }
    });
    $run();

    return $queries;
}

it('reads the history of a month newest first without a full scan, through an index', function () {
    $queries = batchQueries('intake_ticket_batches', fn () => app(IntakeTicketBatchRepository::class)
        ->recent('2030-03-01', $this->governorates, IntakeBatchService::LIMIT));

    expect($queries)->not->toBeEmpty();
    foreach ($queries as $query) {
        $this->assertNoFullScan($query['sql'], $query['bindings']);
        foreach (DB::select('EXPLAIN '.$query['sql'], $query['bindings']) as $row) {
            expect($row->key)->not->toBeNull();
        }
    }
});

it('reads the history of one governorate of a month by index', function () {
    $queries = batchQueries('intake_ticket_batches', fn () => app(IntakeTicketBatchRepository::class)
        ->recent('2030-03-01', [$this->governorates[0]], IntakeBatchService::LIMIT));

    foreach ($queries as $query) {
        $this->assertNoFullScan($query['sql'], $query['bindings']);
    }
});

it('counts the tickets of a few batches through the batch index', function () {
    $ids = DB::table('intake_tickets')->distinct()->limit(3)->pluck('batch_id')->all();
    $sql = 'select batch_id, count(*) from intake_tickets where batch_id in (?, ?, ?) group by batch_id';

    $this->assertNoFullScan($sql, $ids);
    $this->assertUsesIndex($sql, 'idx_intake_tickets_batch', $ids);

    $queries = batchQueries('intake_tickets', fn () => app(IntakeTicketRepository::class)->statsByBatch($ids, CarbonImmutable::now()));
    expect($queries)->toHaveCount(1);
    $this->assertNoFullScan($queries[0]['sql'], $queries[0]['bindings']);
});

it('lists the tickets of one batch by index', function () {
    $batch = (int) DB::table('intake_tickets')->value('batch_id');
    $row = DB::table('intake_ticket_batches')->where('id', $batch)->first(['governorate_id', 'period']);
    $filters = new IntakeTicketFilters(CarbonImmutable::parse($row->period), (int) $row->governorate_id, null, null, $batch);

    $queries = batchQueries('intake_tickets', fn () => app(IntakeTicketRepository::class)->paginate($filters, CarbonImmutable::now(), null));

    expect($queries)->not->toBeEmpty();
    foreach ($queries as $query) {
        $this->assertNoFullScan($query['sql'], $query['bindings']);
    }
});
