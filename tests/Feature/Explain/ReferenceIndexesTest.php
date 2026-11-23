<?php

use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

// Table 11.2: reference tables and lookup_aliases (DATA_MODEL 7.1, Q16).
beforeEach(function () {
    $this->data = ExplainDataset::reference();
    $this->probe = $this->data->probe;
});

afterAll(fn () => ExplainDataset::purge());

it('finds a governorate, a task and a committee by normalized name', function () {
    $this->assertAccessPath('select id from governorates where name_normalized = ?', 'governorates', 'uq_governorates_name', ['const'], ['g1']);
    $this->assertAccessPath('select id from org_tasks where name_normalized = ?', 'org_tasks', 'uq_org_tasks_name', ['const'], ['t1']);
    $this->assertAccessPath('select id from committees where name_normalized = ?', 'committees', 'uq_committees_name', ['const'], ['c1']);
});

it('finds a sector by governorate and name, and a region by sector and name', function () {
    $this->assertAccessPath('select id from sectors where governorate_id = ? and name_normalized = ?', 'sectors', 'uq_sectors_gov_name', ['const'], [1, 's1']);
    $this->assertAccessPath('select id from regions where sector_id = ? and name_normalized = ?', 'regions', 'uq_regions_sector_name', ['const'], [1, 'r1']);
});

it('Q16 resolves an alias with a const access', function () {
    $this->assertAccessPath(
        'select target_id from lookup_aliases where type = ? and scope_id = ? and alias_normalized = ?',
        'lookup_aliases', 'uq_lookup_aliases_scope', ['const'], array_values($this->probe['alias']),
    );
});

it('lists the aliases of one target', function () {
    $this->assertAccessPath('select id from lookup_aliases where type = ? and target_id = ?', 'lookup_aliases', 'idx_lookup_aliases_target', ['ref'], ['governorate', 3]);
});

it('finds aliases by the user who created them', function () {
    $this->assertAccessPath('select id from lookup_aliases where created_by = ?', 'lookup_aliases', 'idx_lookup_aliases_created_by', ['ref'], [$this->data->userIds[0]]);
});
