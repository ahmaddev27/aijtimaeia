<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\AssertionFailedError;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

// Self-test of the helper on a throwaway table, so it proves itself on MySQL
// independently of the application schema.
const EXPLAIN_SELFTEST_TABLE = 'explain_selftest';

beforeEach(function () {
    Schema::dropIfExists(EXPLAIN_SELFTEST_TABLE);
    Schema::create(EXPLAIN_SELFTEST_TABLE, function (Blueprint $table) {
        $table->id();
        $table->unsignedInteger('indexed_code')->unique('explain_selftest_indexed_code_unique');
        $table->unsignedInteger('plain_code');
    });

    // Enough rows that the optimizer prefers the index over scanning.
    $rows = array_map(
        fn (int $i) => ['indexed_code' => $i, 'plain_code' => $i],
        range(1, 2000),
    );
    foreach (array_chunk($rows, 1000) as $chunk) {
        DB::table(EXPLAIN_SELFTEST_TABLE)->insert($chunk);
    }
    DB::statement('ANALYZE TABLE '.EXPLAIN_SELFTEST_TABLE);
});

afterEach(function () {
    Schema::dropIfExists(EXPLAIN_SELFTEST_TABLE);
});

it('passes an indexed lookup', function () {
    $sql = 'select id from '.EXPLAIN_SELFTEST_TABLE.' where indexed_code = ?';

    $this->assertNoFullScan($sql, [1500]);
    $this->assertUsesIndex($sql, 'explain_selftest_indexed_code_unique', [1500]);
});

it('accepts a query builder', function () {
    $query = DB::table(EXPLAIN_SELFTEST_TABLE)->select('id')->where('indexed_code', 7);

    $this->assertNoFullScan($query);
    $this->assertUsesIndex($query, 'explain_selftest_indexed_code_unique');
});

it('fails assertNoFullScan on a query without an index', function () {
    $sql = 'select id from '.EXPLAIN_SELFTEST_TABLE.' where plain_code = ?';

    expect(fn () => $this->assertNoFullScan($sql, [1500]))
        ->toThrow(AssertionFailedError::class, 'Full table scan');
});

it('fails assertUsesIndex on a query without an index', function () {
    $sql = 'select id from '.EXPLAIN_SELFTEST_TABLE.' where plain_code = ?';

    expect(fn () => $this->assertUsesIndex($sql, 'explain_selftest_indexed_code_unique', [1500]))
        ->toThrow(AssertionFailedError::class, 'not used');
});

it('asserts the index and access type of one table', function () {
    $sql = 'select id from '.EXPLAIN_SELFTEST_TABLE.' where indexed_code = ?';

    $this->assertAccessPath($sql, EXPLAIN_SELFTEST_TABLE, 'explain_selftest_indexed_code_unique', ['const'], [1500]);

    expect(fn () => $this->assertAccessPath($sql, EXPLAIN_SELFTEST_TABLE, 'another_index', ['const'], [1500]))
        ->toThrow(AssertionFailedError::class, 'should use [another_index]')
        ->and(fn () => $this->assertAccessPath($sql, EXPLAIN_SELFTEST_TABLE, 'explain_selftest_indexed_code_unique', ['range'], [1500]))
        ->toThrow(AssertionFailedError::class, 'is not in [range]');
});

it('does not treat the temporary UNION RESULT row as a table scan', function () {
    $sql = 'select id from '.EXPLAIN_SELFTEST_TABLE.' where indexed_code = ? union select id from '.EXPLAIN_SELFTEST_TABLE.' where indexed_code = ?';

    $this->assertNoFullScan($sql, [10, 20]);
});
