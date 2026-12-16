<?php

use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

// DATA_MODEL 7.1 and table 11.2: persons, person_roles, source_records, data_reviews and import_runs.
// One file so the large dataset is seeded once. The SQL is the documented shape; the volume comes from ExplainDataset.
beforeEach(function () {
    $this->data = ExplainDataset::seeded();
    $this->probe = $this->data->probe;
});

afterAll(fn () => ExplainDataset::purge());

const PERSON_COLUMNS = 'id, full_name, governorate_id, sector_id, region_id';

it('Q1 looks a person up by national id with a const access', function () {
    $sql = 'select '.PERSON_COLUMNS.' from persons where national_id = ? and deleted_at is null';

    $this->assertAccessPath($sql, 'persons', 'uq_persons_national_id', ['const'], [$this->probe['national_id']]);
    expect((int) $this->explainRows($sql, [$this->probe['national_id']])[0]->rows)->toBe(1);
});

it('Q2a looks a person up by a full phone number through both phone indexes', function () {
    $sql = 'select id from persons where phone_primary = ? union select id from persons where phone_secondary = ?';
    $bindings = [$this->probe['phone'], $this->probe['phone_secondary']];

    $this->assertNoFullScan($sql, $bindings);
    $rows = array_values(array_filter($this->explainRows($sql, $bindings), fn ($row) => $row->table === 'persons'));
    expect(array_column($rows, 'key'))->toBe(['idx_persons_phone_primary', 'idx_persons_phone_secondary'])
        ->and(array_column($rows, 'type'))->toBe(['ref', 'ref']);
});

it('Q2b looks a person up by a phone prefix with a range access on both indexes', function () {
    $sql = 'select id from persons where phone_primary like ? union select id from persons where phone_secondary like ?';
    $bindings = [substr($this->probe['phone'], 0, 6).'%', substr($this->probe['phone_secondary'], 0, 6).'%'];

    $this->assertNoFullScan($sql, $bindings);
    $rows = array_values(array_filter($this->explainRows($sql, $bindings), fn ($row) => $row->table === 'persons'));
    expect(array_column($rows, 'key'))->toBe(['idx_persons_phone_primary', 'idx_persons_phone_secondary'])
        ->and(array_column($rows, 'type'))->toBe(['range', 'range']);
});

it('Q3 searches a name through the fulltext index', function () {
    $sql = 'select id from persons where match(search_name, other_search_names) against(? in boolean mode) and deleted_at is null order by full_name, id limit 50';
    $bindings = ['+'.$this->probe['name_word'].'*'];

    $this->assertAccessPath($sql, 'persons', 'ft_persons_names', ['fulltext'], $bindings);
});

it('Q3 with a long and a short word still starts from the fulltext index', function () {
    $sql = 'select id from persons where match(search_name, other_search_names) against(? in boolean mode)'
        .' and (search_name like ? or search_name like ?) order by full_name, id limit 50';
    $bindings = ['+'.$this->probe['name_word'].'*', 'م%', '% م%'];

    $this->assertAccessPath($sql, 'persons', 'ft_persons_names', ['fulltext'], $bindings);
});

// The single documented exception (DATA_MODEL 7.3): when every word is shorter than 3 letters the search is
// LIKE only and scans. This test pins that, so any other full scan is a regression and this one is deliberate.
it('Q3 allows a full scan only when every word is short', function () {
    $sql = 'select id from persons where (search_name like ? or search_name like ?)';
    $bindings = [$this->probe['short_word'].'%', '% '.$this->probe['short_word'].'%'];

    $types = array_column(array_filter($this->explainRows($sql, $bindings), fn ($row) => $row->table === 'persons'), 'type');
    expect($types)->toContain('ALL');
});

it('Q4 filters the structure by governorate, then sector, then region and uses a longer key each time', function () {
    $lengths = [];
    // A governorate alone is covered by the narrower idx_persons_gov_name too (#48), and the optimizer may take either.
    foreach ([
        'governorate_id = ?' => [3],
        'governorate_id = ? and sector_id = ?' => [3, 9],
        'governorate_id = ? and sector_id = ? and region_id = ?' => [3, 9, 33],
    ] as $where => $bindings) {
        $sql = "select id from persons where {$where} and deleted_at is null";
        $key = $this->explainRows($sql, $bindings)[0]->key;
        expect($key)->toBeIn($bindings === [3] ? ['idx_persons_structure', 'idx_persons_gov_name'] : ['idx_persons_structure']);
        $this->assertAccessPath($sql, 'persons', $key, ['ref'], $bindings);
        $lengths[] = (int) $this->explainRows($sql, $bindings)[0]->key_len;
    }

    expect($lengths[0])->toBeLessThanOrEqual($lengths[1])->and($lengths[1])->toBeLessThan($lengths[2]);
});

it('uses the single-column indexes for sector and region', function () {
    $this->assertAccessPath('select id from persons where sector_id = ?', 'persons', 'idx_persons_sector', ['ref'], [9]);
    $this->assertAccessPath('select id from persons where region_id = ?', 'persons', 'idx_persons_region', ['ref'], [33]);
});

it('Q5a filters by org task', function () {
    $this->assertAccessPath('select id from persons where org_task_id = ?', 'persons', 'idx_persons_org_task', ['ref'], [5]);
});

it('Q5b filters by the leadership and allowance lists', function () {
    $this->assertAccessPath('select id from persons where is_leadership = 1', 'persons', 'idx_persons_is_leadership', ['ref']);
    $this->assertAccessPath('select id from persons where in_allowance_list = 1', 'persons', 'idx_persons_in_allowance', ['ref']);
});

it('Q5c finds the ids that need review with a range access', function () {
    $sql = "select id from persons where id_status in ('invalid_checksum','invalid_format','missing')";

    $this->assertAccessPath($sql, 'persons', 'idx_persons_id_status', ['range']);
});

it('Q5d filters by committee through person_roles then the primary key', function () {
    $sql = 'select id from persons where id in (select person_id from person_roles where committee_id = ?)';

    $this->assertNoFullScan($sql, [4]);
    $this->assertAccessPath($sql, 'person_roles', 'idx_person_roles_committee', ['ref'], [4]);
});

it('uses the audit-column foreign key indexes', function () {
    $user = $this->data->userIds[0];

    $this->assertAccessPath('select id from persons where created_by = ?', 'persons', 'idx_persons_created_by', ['ref'], [$user]);
    $this->assertAccessPath('select id from persons where updated_by = ?', 'persons', 'idx_persons_updated_by', ['ref'], [$user]);
});

it('Q6 orders by name, national id and id without a filesort when there is no filter', function () {
    foreach ([
        'full_name, id' => 'idx_persons_full_name',
        'national_id, id' => 'uq_persons_national_id',
        'id' => 'PRIMARY',
    ] as $order => $index) {
        $sql = "select id from persons where deleted_at is null order by {$order} limit 50";
        $this->assertAccessPath($sql, 'persons', $index, ['index']);
        expect($this->explainRows($sql, [])[0]->Extra ?? '')->not->toContain('filesort');
    }
});

it('Q6 sorts only the matching rows when a filter is present', function () {
    $sql = 'select id from persons where org_task_id = ? and deleted_at is null order by full_name, id limit 50';

    $this->assertNoFullScan($sql, [5]);
});

it('Q7a pages the ids of a filtered, sorted list without a full scan', function () {
    $sql = 'select id from persons where governorate_id = ? and deleted_at is null order by full_name, id limit 100 offset 0';

    $this->assertNoFullScan($sql, [3]);
});

it('Q7b fetches a page of rows by primary key with a range access', function () {
    $ids = range(100, 199);
    $sql = 'select '.PERSON_COLUMNS.' from persons where id in ('.implode(',', array_fill(0, 100, '?')).') and deleted_at is null';

    $this->assertAccessPath($sql, 'persons', 'PRIMARY', ['range'], $ids);
    expect((int) $this->explainRows($sql, $ids)[0]->rows)->toBeLessThanOrEqual(100);
});

it('Q7c counts a filtered list through its filter index', function () {
    $sql = 'select count(*) from persons where governorate_id = ? and deleted_at is null';
    $key = $this->explainRows($sql, [3])[0]->key;
    expect($key)->toBeIn(['idx_persons_structure', 'idx_persons_gov_name']);
    $this->assertAccessPath($sql, 'persons', $key, ['ref'], [3]);
});

it('Q7c counts the whole table from the smallest secondary index', function () {
    $row = $this->explainRows('select count(*) from persons', [])[0];

    expect($row->type)->toBe('index')->and($row->Extra)->toContain('Using index');
});

it('Q11c groups people by structure from the covering index', function () {
    $sql = 'select governorate_id, sector_id, region_id, count(*) from persons group by governorate_id, sector_id, region_id';
    $row = $this->explainRows($sql, [])[0];

    expect($row->key)->toBe('idx_persons_structure')->and($row->type)->toBe('index')->and($row->Extra)->toContain('Using index');
});

it('Q13 lists the roles of a person through the unique index prefix', function () {
    $this->assertAccessPath('select id, source, title from person_roles where person_id = ?', 'person_roles', 'uq_person_roles_unique', ['ref'], [$this->probe['role_person_id']]);
});

it('filters roles by org task', function () {
    $this->assertAccessPath('select id from person_roles where org_task_id = ?', 'person_roles', 'idx_person_roles_org_task', ['ref'], [5]);
});

it('filters roles by committee', function () {
    $this->assertAccessPath('select id from person_roles where committee_id = ?', 'person_roles', 'idx_person_roles_committee', ['ref'], [5]);
});

it('Q15 lists the sources of a person', function () {
    $this->assertAccessPath('select id, source, sheet_name, `row_number` from source_records where person_id = ?', 'source_records', 'idx_source_records_person', ['ref'], [500]);
});

it('finds a source row by its position', function () {
    $this->assertAccessPath(
        'select id from source_records where source = ? and sheet_name = ? and `row_number` = ?',
        'source_records', 'uq_source_records_position', ['const'],
        ['main', $this->probe['source_sheet'], $this->probe['source_row']],
    );
});

it('finds source rows by hash and by import run', function () {
    $this->assertAccessPath('select id from source_records where row_hash = ?', 'source_records', 'idx_source_records_row_hash', ['ref'], [$this->probe['row_hash']]);
    $this->assertAccessPath('select id from source_records where import_run_id = ?', 'source_records', 'idx_source_records_run', ['ref'], [7]);
});

it('Q12 lists the open reviews, optionally by type, in id order', function () {
    $this->assertAccessPath("select id from data_reviews where status = 'open' order by id limit 50", 'data_reviews', 'idx_data_reviews_status_type', ['ref']);
    $this->assertAccessPath("select id from data_reviews where status = 'open' and type = ? order by id limit 50", 'data_reviews', 'idx_data_reviews_status_type', ['ref'], ['name_conflict']);
});

it('finds a review by its key', function () {
    $this->assertAccessPath('select id from data_reviews where review_key = ?', 'data_reviews', 'uq_data_reviews_key', ['const'], [$this->probe['review_key']]);
});

it('finds reviews by person, run, source record and resolver', function () {
    $this->assertAccessPath('select id from data_reviews where person_id = ?', 'data_reviews', 'idx_data_reviews_person', ['ref'], [500]);
    $this->assertAccessPath('select id from data_reviews where import_run_id = ?', 'data_reviews', 'idx_data_reviews_run', ['ref'], [7]);
    $this->assertAccessPath('select id from data_reviews where source_record_id = ?', 'data_reviews', 'idx_data_reviews_source_record', ['ref'], [500]);
    $this->assertAccessPath('select id from data_reviews where resolved_by = ?', 'data_reviews', 'idx_data_reviews_resolved_by', ['ref'], [$this->data->userIds[0]]);
});

it('lists import runs by status, newest first', function () {
    $this->assertAccessPath("select id from import_runs where status = 'completed' order by started_at desc limit 20", 'import_runs', 'idx_import_runs_status', ['ref']);
});

it('finds import runs by starter', function () {
    $this->assertAccessPath('select id from import_runs where started_by = ?', 'import_runs', 'idx_import_runs_started_by', ['ref'], [$this->data->userIds[0]]);
});
