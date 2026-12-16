<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Updates the same columns of many rows of one table by key with ONE statement per chunk:
 * `UPDATE t SET c = CASE id WHEN ? THEN ? ... END WHERE id IN (...)`.
 *
 * WHY not `upsert` (INSERT ... ON DUPLICATE KEY UPDATE) for a FULLTEXT-indexed column: on MySQL 8.4 InnoDB a multi-row
 * upsert that changes such a column re-indexes only the LAST row of the statement. The other rows silently drop out of
 * the FULLTEXT index and are found by no name at all (#385: 1,965 rows updated in 98 statements, 98 found). One CASE
 * update, a joined update and single-row updates all index every row. `tests/Arch/NoUpsertOnNameIndexTest.php` fails
 * the build when code upserts a name-index column of `persons`.
 *
 * Table, key and column names come from code only; every value is a bound parameter. `updated_at` is not touched.
 */
final class BulkUpdateByKey
{
    public const CHUNK = 500;

    private const IDENTIFIER = '/^[a-z_][a-z0-9_]*$/';

    /**
     * @param  list<array<string, mixed>>  $rows  each holds the key and every column to write; a null clears the column
     * @param  list<string>  $columns  the columns to write
     * @param  list<string>  $jsonColumns  the columns (among $columns) whose non-null values are already JSON text
     * @return int the number of rows the database reports as changed
     */
    public function update(string $table, array $rows, array $columns, array $jsonColumns = [], string $key = 'id'): int
    {
        $this->assertIdentifiers([$table, $key, ...$columns]);
        $changed = 0;

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            [$sql, $bindings] = $this->statement($table, $key, $chunk, $columns, $jsonColumns);
            $changed += DB::update($sql, $bindings);
        }

        return $changed;
    }

    /**
     * @param  list<array<string, mixed>>  $chunk
     * @param  list<string>  $columns
     * @param  list<string>  $jsonColumns
     * @return array{0: string, 1: list<mixed>}
     */
    private function statement(string $table, string $key, array $chunk, array $columns, array $jsonColumns): array
    {
        $bindings = [];
        $assignments = [];

        foreach ($columns as $column) {
            $branches = [];

            foreach ($chunk as $row) {
                $value = $row[$column] ?? null;
                $branches[] = 'WHEN ? THEN '.($value === null ? 'NULL' : (in_array($column, $jsonColumns, true) ? 'CAST(? AS JSON)' : '?'));
                array_push($bindings, $row[$key], ...($value === null ? [] : [$value]));
            }

            $assignments[] = "`{$column}` = CASE `{$key}` ".implode(' ', $branches).' END';
        }

        $keys = array_column($chunk, $key);
        $sql = "UPDATE `{$table}` SET ".implode(', ', $assignments)." WHERE `{$key}` IN (".implode(', ', array_fill(0, count($keys), '?')).')';

        return [$sql, [...$bindings, ...$keys]];
    }

    /** @param  list<string>  $names */
    private function assertIdentifiers(array $names): void
    {
        foreach ($names as $name) {
            preg_match(self::IDENTIFIER, $name) === 1 || throw new InvalidArgumentException('Invalid SQL identifier.');
        }
    }
}
