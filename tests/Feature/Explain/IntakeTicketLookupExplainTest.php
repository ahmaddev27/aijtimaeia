<?php

use App\Enums\IntakeTicketDisplayStatus;
use App\Repositories\Contracts\IntakeTicketRepository;
use App\Services\Intake\IntakeTicketFilters;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

const INTAKE_EXPLAIN_MONTHS = 12;

beforeEach(function () {
    ExplainDataset::seeded();
    $governorates = DB::table('governorates')->pluck('id')->all();
    DB::table('intake_tickets')->delete();
    $rows = [];

    foreach ($governorates as $governorate) {
        foreach (range(0, INTAKE_EXPLAIN_MONTHS - 1) as $month) {
            foreach (range(1, 22) as $n) {
                $rows[] = intakeExplainRow($governorate, $month, $n);
            }
        }
    }

    foreach (array_chunk($rows, 500) as $chunk) {
        DB::table('intake_tickets')->insert($chunk);
    }
    DB::statement('ANALYZE TABLE intake_tickets');
});

// The facade is gone by the time afterAll runs, so the tickets go after each test; purge() needs none.
afterEach(fn () => DB::table('intake_tickets')->delete());

afterAll(fn () => ExplainDataset::purge());

/** @return array<string, mixed> a fake ticket: the first ten of each month are expired and long released (as after the daily clean-up), except the very first, which still holds its number */
function intakeExplainRow(int $governorate, int $month, int $n): array
{
    $hash = hash('sha256', "explain-{$governorate}-{$month}-{$n}");
    $status = match (true) {
        $n % 11 === 0 => 'used',
        $n % 7 === 0 => 'revoked',
        default => 'active',
    };

    return [
        'governorate_id' => $governorate, 'period' => CarbonImmutable::parse('2030-01-01')->addMonths($month)->toDateString(),
        'code_hmac' => $hash, 'active_code_hmac' => $status === 'active' && ($n === 1 || $n > 10) ? $hash : null, 'code_encrypted' => 'x',
        'expires_at' => $n <= 10 ? '2020-01-01 00:00:00' : '2040-01-01 00:00:00', 'status' => $status,
        'created_at' => now(), 'updated_at' => now(),
    ];
}

/**
 * Runs the callback and returns the queries it sent to intake_tickets.
 *
 * @return list<array{sql: string, bindings: array<int, mixed>}>
 */
function intakeQueries(Closure $run): array
{
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        if (str_contains($query->sql, 'intake_tickets')) {
            $queries[] = ['sql' => $query->sql, 'bindings' => $query->bindings];
        }
    });
    $run();

    return $queries;
}

// The public form finds the ticket of a typed number through the unique index of the active numbers.
it('finds an active ticket by its number as a constant read of the unique active index', function () {
    $sql = 'select id from intake_tickets where active_code_hmac = ? limit 1';
    $bindings = [hash('sha256', 'explain-'.DB::table('governorates')->min('id').'-0-12')];

    $this->assertNoFullScan($sql, $bindings);
    $this->assertAccessPath($sql, 'intake_tickets', 'uq_intake_tickets_active_code_hmac', ['const'], $bindings);
});

// The admin search by number reads the permanent hash through its plain index, so a used or revoked ticket is found too.
it('finds any ticket by the permanent hash of its number through its index', function () {
    $sql = 'select id from intake_tickets where code_hmac = ?';
    $bindings = [hash('sha256', 'explain-'.DB::table('governorates')->min('id').'-0-7')];

    $this->assertNoFullScan($sql, $bindings);
    $this->assertAccessPath($sql, 'intake_tickets', 'idx_intake_tickets_code_hmac', ['ref'], $bindings);
});

it('serves the paged ticket list of a month and governorate by index for every status', function (?IntakeTicketDisplayStatus $status) {
    $governorate = (int) DB::table('governorates')->min('id');
    $filters = new IntakeTicketFilters(CarbonImmutable::parse('2030-03-01'), $governorate, $status, null);

    $queries = intakeQueries(fn () => app(IntakeTicketRepository::class)->paginate($filters, CarbonImmutable::now(), null));

    expect($queries)->not->toBeEmpty();
    foreach ($queries as $query) {
        $this->assertNoFullScan($query['sql'], $query['bindings']);
        foreach (DB::select('EXPLAIN '.$query['sql'], $query['bindings']) as $row) {
            expect($row->key)->not->toBeNull();
        }
    }
})->with([[null], [IntakeTicketDisplayStatus::Active], [IntakeTicketDisplayStatus::Expired], [IntakeTicketDisplayStatus::Used], [IntakeTicketDisplayStatus::Revoked]]);

it('serves the list of a month for every governorate by the period index', function () {
    $filters = new IntakeTicketFilters(CarbonImmutable::parse('2030-03-01'), null, null, null);

    $queries = intakeQueries(fn () => app(IntakeTicketRepository::class)->paginate($filters, CarbonImmutable::now(), null));

    foreach ($queries as $query) {
        $this->assertNoFullScan($query['sql'], $query['bindings']);
    }
});

it('reads the counts of a month through the period index', function () {
    $queries = intakeQueries(fn () => app(IntakeTicketRepository::class)->statsFor('2030-03-01', CarbonImmutable::now()));

    expect($queries)->toHaveCount(1);
    $this->assertNoFullScan($queries[0]['sql'], $queries[0]['bindings']);
    $this->assertUsesIndex($queries[0]['sql'], 'idx_intake_tickets_period_scope', $queries[0]['bindings']);
});

it('finds the expired tickets that still hold a number through the release index', function () {
    $queries = intakeQueries(fn () => app(IntakeTicketRepository::class)->releaseExpiredCodes(CarbonImmutable::now(), 1000));

    expect($queries)->not->toBeEmpty();
    $select = collect($queries)->first(fn (array $query): bool => str_starts_with($query['sql'], 'select'));
    $this->assertNoFullScan($select['sql'], $select['bindings']);
    $this->assertUsesIndex($select['sql'], 'idx_intake_tickets_release', $select['bindings']);
});
