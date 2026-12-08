<?php

use App\Repositories\Eloquent\EloquentLookupRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/** Whether some index of the table starts with the column, so an EXISTS on it never scans the table. */
function leadsAnIndex(string $table, string $column): bool
{
    return DB::table('information_schema.statistics')
        ->where('table_schema', DB::getDatabaseName())
        ->where('table_name', $table)
        ->where('column_name', $column)
        ->where('seq_in_index', 1)
        ->exists();
}

it('serves the in-use check of a governorate from an index on every table that points at it', function (string $table) {
    expect(leadsAnIndex($table, 'governorate_id'))->toBeTrue("{$table}.governorate_id has no leading index");
})->with(EloquentLookupRepository::GOVERNORATE_REFERENCES);

it('serves the active-account check and the member-request check from indexes', function () {
    expect(leadsAnIndex('users', 'governorate_id'))->toBeTrue()
        ->and(leadsAnIndex('member_requests', 'person_id'))->toBeTrue();
});

it('checks every table that has a foreign key to governorates', function () {
    $referencing = DB::table('information_schema.key_column_usage')
        ->selectRaw('TABLE_NAME AS table_name')
        ->where('table_schema', DB::getDatabaseName())
        ->where('referenced_table_name', 'governorates')
        ->pluck('table_name')
        ->unique()
        ->all();
    $covered = [...EloquentLookupRepository::GOVERNORATE_REFERENCES, 'sectors', 'users', 'persons'];

    expect(array_values(array_diff($referencing, $covered)))->toBe([]);
});
