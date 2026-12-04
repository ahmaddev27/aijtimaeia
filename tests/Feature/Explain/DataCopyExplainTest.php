<?php

use App\Repositories\Contracts\DataCopyRepository;
use Database\Seeders\PerformanceSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\CommittedData;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

// The full data copy reads people and roles by keyset on the primary key, and counts both tables for the audit entry.
beforeEach(function () {
    CommittedData::track();
    if (DB::table('persons')->count() === 0) {
        (new PerformanceSeeder)->withCount(6000)->run();
        DB::statement('ANALYZE TABLE persons, person_roles');
    }
});

afterAll(fn () => CommittedData::purge());

/** @return list<array{0: string, 1: array<int, mixed>}> every statement the callback runs */
function copyStatements(Closure $read): array
{
    $captured = [];
    DB::listen(function ($executed) use (&$captured) {
        $captured[] = [$executed->sql, $executed->bindings];
    });
    $read(app(DataCopyRepository::class));

    return $captured;
}

it('reads a batch of people by keyset on the primary key', function () {
    $statements = copyStatements(fn (DataCopyRepository $copy) => $copy->personBatch(1000, 1000));

    expect($statements)->toHaveCount(1);
    [$sql, $bindings] = $statements[0];
    expect($sql)->not->toContain('offset')->not->toContain('select *');
    $this->assertNoFullScan($sql, $bindings);
    $this->assertAccessPath($sql, 'persons', 'PRIMARY', ['range'], $bindings);
});

it('reads a batch of roles by keyset, with the person from one join', function () {
    $statements = copyStatements(fn (DataCopyRepository $copy) => $copy->roleBatch(1000, 1000));

    expect($statements)->toHaveCount(1);
    [$sql, $bindings] = $statements[0];
    expect($sql)->not->toContain('offset');
    $this->assertNoFullScan($sql, $bindings);
    $this->assertAccessPath($sql, 'person_roles', 'PRIMARY', ['range'], $bindings);
    $this->assertAccessPath($sql, 'persons', 'PRIMARY', ['eq_ref'], $bindings);
});

it('counts people and roles without a full table scan', function () {
    $statements = copyStatements(function (DataCopyRepository $copy) {
        $copy->countPersons();
        $copy->countRoles();
    });

    expect($statements)->toHaveCount(2);
    foreach ($statements as [$sql, $bindings]) {
        $this->assertNoFullScan($sql, $bindings);
    }
});
