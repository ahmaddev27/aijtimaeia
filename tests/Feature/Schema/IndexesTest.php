<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

const BTREE = 'BTREE';
const FULLTEXT = 'FULLTEXT';

/** @return array<string, array<string, array{0: list<string>, 1: bool, 2: string}>> table => name => [columns, unique, type] */
function expectedIndexes(): array
{
    $pk = ['PRIMARY' => [['id'], true, BTREE]];

    return [
        'governorates' => $pk + ['uq_governorates_name' => [['name_normalized'], true, BTREE]],
        'sectors' => $pk + ['uq_sectors_gov_name' => [['governorate_id', 'name_normalized'], true, BTREE]],
        'regions' => $pk + ['uq_regions_sector_name' => [['sector_id', 'name_normalized'], true, BTREE]],
        'org_tasks' => $pk + ['uq_org_tasks_name' => [['name_normalized'], true, BTREE]],
        'committees' => $pk + ['uq_committees_name' => [['name_normalized'], true, BTREE]],
        'lookup_aliases' => $pk + [
            'uq_lookup_aliases_scope' => [['type', 'scope_id', 'alias_normalized'], true, BTREE],
            'idx_lookup_aliases_target' => [['type', 'target_id'], false, BTREE],
            'idx_lookup_aliases_created_by' => [['created_by'], false, BTREE],
        ],
        'persons' => $pk + [
            'uq_persons_national_id' => [['national_id'], true, BTREE],
            'ft_persons_names' => [['search_name', 'other_search_names'], false, FULLTEXT],
            'idx_persons_structure' => [['governorate_id', 'sector_id', 'region_id'], false, BTREE],
            'idx_persons_gov_name' => [['governorate_id', 'full_name', 'deleted_at'], false, BTREE],
            'idx_persons_sector' => [['sector_id'], false, BTREE],
            'idx_persons_region' => [['region_id'], false, BTREE],
            'idx_persons_org_task' => [['org_task_id'], false, BTREE],
            'idx_persons_phone_primary' => [['phone_primary'], false, BTREE],
            'idx_persons_phone_secondary' => [['phone_secondary'], false, BTREE],
            'idx_persons_is_leadership' => [['is_leadership'], false, BTREE],
            'idx_persons_in_allowance' => [['in_allowance_list'], false, BTREE],
            'idx_persons_id_status' => [['id_status'], false, BTREE],
            'idx_persons_full_name' => [['full_name'], false, BTREE],
            'idx_persons_created_by' => [['created_by'], false, BTREE],
            'idx_persons_updated_by' => [['updated_by'], false, BTREE],
            'idx_persons_is_deleted' => [[null], false, BTREE],
        ],
        'person_roles' => $pk + [
            'uq_person_roles_unique' => [['person_id', 'source', 'title_normalized', 'committee_key'], true, BTREE],
            'idx_person_roles_committee' => [['committee_id'], false, BTREE],
            'idx_person_roles_org_task' => [['org_task_id'], false, BTREE],
            'idx_person_roles_source_title' => [['source', 'title_normalized', 'person_id'], false, BTREE],
        ],
        'import_runs' => $pk + [
            'idx_import_runs_status' => [['status', 'started_at'], false, BTREE],
            'idx_import_runs_started_by' => [['started_by'], false, BTREE],
        ],
        'source_records' => $pk + [
            'uq_source_records_position' => [['source', 'sheet_name', 'row_number'], true, BTREE],
            'idx_source_records_row_hash' => [['row_hash'], false, BTREE],
            'idx_source_records_person' => [['person_id'], false, BTREE],
            'idx_source_records_run' => [['import_run_id'], false, BTREE],
        ],
        'data_reviews' => $pk + [
            'uq_data_reviews_key' => [['review_key'], true, BTREE],
            'idx_data_reviews_status_type' => [['status', 'type'], false, BTREE],
            'idx_data_reviews_person' => [['person_id'], false, BTREE],
            'idx_data_reviews_run' => [['import_run_id'], false, BTREE],
            'idx_data_reviews_source_record' => [['source_record_id'], false, BTREE],
            'idx_data_reviews_resolved_by' => [['resolved_by'], false, BTREE],
        ],
        'saved_lists' => $pk + [
            'uq_saved_lists_name' => [['name_key'], true, BTREE],
            'idx_saved_lists_created_by' => [['created_by'], false, BTREE],
        ],
        'saved_list_files' => $pk + [
            'uq_saved_list_files_sheet' => [['file_sha256', 'sheet_index'], true, BTREE],
            'idx_saved_list_files_list' => [['saved_list_id'], false, BTREE],
            'idx_saved_list_files_created_by' => [['created_by'], false, BTREE],
        ],
        'saved_list_rows' => $pk + [
            'uq_saved_list_rows_row' => [['saved_list_file_id', 'row_number'], true, BTREE],
            'idx_saved_list_rows_list' => [['saved_list_id'], false, BTREE],
            'idx_saved_list_rows_waiting' => [['saved_list_id', 'wait_reason'], false, BTREE],
            'idx_saved_list_rows_person' => [['person_id'], false, BTREE],
        ],
    ];
}

/** @return array<string, array{0: list<string>, 1: bool, 2: string}> */
function actualIndexes(string $table): array
{
    $indexes = [];
    foreach (DB::select("SHOW INDEX FROM `{$table}`") as $row) {
        $indexes[$row->Key_name][0][(int) $row->Seq_in_index] = $row->Column_name;
        $indexes[$row->Key_name][1] = (int) $row->Non_unique === 0;
        $indexes[$row->Key_name][2] = $row->Index_type;
    }

    return array_map(function (array $index) {
        ksort($index[0]);
        $index[0] = array_values($index[0]);

        return $index;
    }, $indexes);
}

/** Foreign key name => ON DELETE rule, as DATA_MODEL.md section 2.4 requires. */
function expectedDeleteRules(): array
{
    return [
        'fk_sectors_governorate' => 'RESTRICT',
        'fk_regions_sector' => 'RESTRICT',
        'fk_lookup_aliases_created_by' => 'SET NULL',
        'fk_persons_governorate' => 'SET NULL',
        'fk_persons_sector' => 'SET NULL',
        'fk_persons_region' => 'SET NULL',
        'fk_persons_org_task' => 'SET NULL',
        'fk_persons_created_by' => 'SET NULL',
        'fk_persons_updated_by' => 'SET NULL',
        'fk_person_roles_person' => 'CASCADE',
        'fk_person_roles_committee' => 'SET NULL',
        'fk_person_roles_org_task' => 'SET NULL',
        'fk_import_runs_started_by' => 'SET NULL',
        'fk_source_records_run' => 'CASCADE',
        'fk_source_records_person' => 'SET NULL',
        'fk_data_reviews_person' => 'SET NULL',
        'fk_data_reviews_run' => 'SET NULL',
        'fk_data_reviews_source_record' => 'SET NULL',
        'fk_data_reviews_resolved_by' => 'SET NULL',
        'fk_saved_lists_created_by' => 'SET NULL',
        'fk_saved_list_files_list' => 'CASCADE',
        'fk_saved_list_files_created_by' => 'SET NULL',
        'fk_saved_list_rows_list' => 'CASCADE',
        'fk_saved_list_rows_file' => 'CASCADE',
        'fk_saved_list_rows_person' => 'RESTRICT',
    ];
}

it('matches the expected index list exactly, with none missing and none extra', function (string $table) {
    $actual = actualIndexes($table);
    $expected = expectedIndexes()[$table];
    ksort($actual);
    ksort($expected);

    expect($actual)->toBe($expected);
})->with(array_keys(expectedIndexes()));

it('has the documented ON DELETE rule on every foreign key', function () {
    $rules = DB::table('information_schema.REFERENTIAL_CONSTRAINTS')
        ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
        ->whereIn('TABLE_NAME', array_keys(expectedIndexes()))
        ->pluck('DELETE_RULE', 'CONSTRAINT_NAME')
        ->all();

    $expected = expectedDeleteRules();
    ksort($rules);
    ksort($expected);

    expect($rules)->toBe($expected);
});

it('indexes every foreign key column as the leading column of some index', function () {
    $foreignKeys = DB::table('information_schema.KEY_COLUMN_USAGE')
        ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
        ->whereIn('TABLE_NAME', array_keys(expectedIndexes()))
        ->whereNotNull('REFERENCED_TABLE_NAME')
        ->get(['TABLE_NAME', 'COLUMN_NAME', 'CONSTRAINT_NAME']);

    expect($foreignKeys)->not->toBeEmpty();

    foreach ($foreignKeys as $foreignKey) {
        $leading = collect(actualIndexes($foreignKey->TABLE_NAME))->map(fn (array $index) => $index[0][0]);
        expect($leading->contains($foreignKey->COLUMN_NAME))
            ->toBeTrue("{$foreignKey->CONSTRAINT_NAME} has no index led by {$foreignKey->COLUMN_NAME}");
    }
});

it('uses the documented collations on exact-match columns', function (string $table, string $column, string $collation) {
    $actual = DB::table('information_schema.COLUMNS')
        ->where('TABLE_SCHEMA', DB::getDatabaseName())
        ->where('TABLE_NAME', $table)
        ->where('COLUMN_NAME', $column)
        ->value('COLLATION_NAME');

    expect($actual)->toBe($collation);
})->with([
    ['persons', 'national_id', 'ascii_bin'],
    ['persons', 'phone_primary', 'ascii_bin'],
    ['persons', 'phone_secondary', 'ascii_bin'],
    ['persons', 'search_name', 'utf8mb4_0900_ai_ci'],
    ['governorates', 'name_normalized', 'utf8mb4_bin'],
    ['sectors', 'name_normalized', 'utf8mb4_bin'],
    ['regions', 'name_normalized', 'utf8mb4_bin'],
    ['org_tasks', 'name_normalized', 'utf8mb4_bin'],
    ['committees', 'name_normalized', 'utf8mb4_bin'],
    ['lookup_aliases', 'alias_normalized', 'utf8mb4_bin'],
    ['person_roles', 'title_normalized', 'utf8mb4_bin'],
    ['source_records', 'row_hash', 'ascii_bin'],
    ['data_reviews', 'review_key', 'ascii_bin'],
    ['saved_lists', 'name_key', 'utf8mb4_bin'],
    ['saved_list_files', 'file_sha256', 'ascii_bin'],
    ['saved_list_rows', 'search_name', 'utf8mb4_0900_ai_ci'],
    ['saved_list_rows', 'national_id', 'ascii_bin'],
    ['saved_list_rows', 'link_source', 'ascii_bin'],
    ['saved_list_rows', 'wait_reason', 'ascii_bin'],
]);

it('keeps soft deletes on persons only among the new tables', function () {
    $withDeletedAt = DB::table('information_schema.COLUMNS')
        ->where('TABLE_SCHEMA', DB::getDatabaseName())
        ->whereIn('TABLE_NAME', array_keys(expectedIndexes()))
        ->where('COLUMN_NAME', 'deleted_at')
        ->pluck('TABLE_NAME')
        ->all();

    expect($withDeletedAt)->toBe(['persons']);
});
