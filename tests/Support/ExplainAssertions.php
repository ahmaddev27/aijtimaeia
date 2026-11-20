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
    /**
     * Fails when any table in the plan is read with a full table scan.
     *
     * @param  array<int, mixed>  $bindings
     */
    protected function assertNoFullScan(string|BuilderContract $query, array $bindings = []): void
    {
        $fullScans = array_filter(
            $this->explainRows($query, $bindings),
            fn (object $row): bool => ($row->type ?? null) === 'ALL',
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
     * @param  array<int, mixed>  $bindings
     * @return array<int, object>
     */
    private function explainRows(string|BuilderContract $query, array $bindings): array
    {
        if ($query instanceof BuilderContract) {
            $bindings = $query->getBindings();
            $query = $query->toSql();
        }

        return DB::select('EXPLAIN '.$query, $bindings);
    }
}
