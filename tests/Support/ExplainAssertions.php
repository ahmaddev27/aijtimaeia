<?php

namespace Tests\Support;

use Illuminate\Contracts\Database\Query\Builder as BuilderContract;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Assert;

/**
 * EXPLAIN-based assertions that run against the real MySQL test database.
 * Every new query pattern adds a test under tests/Feature/Explain that uses these.
 */
trait ExplainAssertions
{
    /** @var list<string> */
    private const ACCEPTED_ACCESS_TYPES = ['const', 'eq_ref', 'ref', 'range', 'fulltext', 'index_merge'];

    /**
     * Fails when any table in the plan is read with a full table scan.
     * Internal temporary tables (<union1,2>, <subquery2>) are not base tables and are skipped.
     *
     * @param  array<int, mixed>  $bindings
     */
    protected function assertNoFullScan(string|BuilderContract $query, array $bindings = []): void
    {
        $fullScans = array_filter(
            $this->explainRows($query, $bindings),
            fn (object $row): bool => ($row->type ?? null) === 'ALL' && ! str_starts_with((string) $row->table, '<'),
        );

        Assert::assertEmpty(
            $fullScans,
            'Full table scan on: '.implode(', ', array_map(fn (object $row): string => (string) $row->table, $fullScans)),
        );
    }

    /**
     * Fails unless the plan uses the named index (or primary key) on some table.
     *
     * @param  array<int, mixed>  $bindings
     */
    protected function assertUsesIndex(string|BuilderContract $query, string $index, array $bindings = []): void
    {
        $used = array_map(
            fn (object $row): ?string => $row->key ?? null,
            $this->explainRows($query, $bindings),
        );

        Assert::assertContains($index, $used, "Index [{$index}] not used; plan keys: ".json_encode($used));
    }

    /**
     * Fails unless every plan row that reads $table uses $index with an accepted access type
     * (DATA_MODEL 7: const, eq_ref, ref, range, fulltext, index_merge; index only where the caller allows it).
     *
     * @param  list<string>  $types
     * @param  array<int, mixed>  $bindings
     */
    protected function assertAccessPath(
        string|BuilderContract $query,
        string $table,
        string $index,
        array $types = self::ACCEPTED_ACCESS_TYPES,
        array $bindings = [],
    ): void {
        $rows = array_values(array_filter(
            $this->explainRows($query, $bindings),
            fn (object $row): bool => ($row->table ?? null) === $table,
        ));

        Assert::assertNotEmpty($rows, "Table [{$table}] is not read by the plan.");

        foreach ($rows as $row) {
            Assert::assertSame($index, $row->key ?? null, "Table [{$table}] should use [{$index}], plan used [".($row->key ?? 'none').'].');
            Assert::assertContains($row->type ?? null, $types, 'Access type ['.($row->type ?? '').'] on ['.$table.'] is not in ['.implode(', ', $types).'].');
        }
    }

    /**
     * Runs a repository call and returns every statement it really sent, so a test explains the query as the code
     * builds it and not a hand-written copy of it.
     *
     * @return list<array{query: string, bindings: array<int, mixed>}>
     */
    protected function sentQueries(\Closure $run): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $run();
        DB::disableQueryLog();

        return array_map(fn (array $entry): array => ['query' => $entry['query'], 'bindings' => $entry['bindings']], DB::getQueryLog());
    }

    /**
     * The plan rows, for assertions on key_len, rows or Extra that the helpers above do not cover.
     *
     * @param  array<int, mixed>  $bindings
     * @return array<int, object>
     */
    protected function explainRows(string|BuilderContract $query, array $bindings): array
    {
        if ($query instanceof BuilderContract) {
            $bindings = $query->getBindings();
            $query = $query->toSql();
        }

        return DB::select('EXPLAIN '.$query, $bindings);
    }
}
