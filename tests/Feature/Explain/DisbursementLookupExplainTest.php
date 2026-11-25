<?php

use Illuminate\Support\Facades\DB;
use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

beforeEach(fn () => ExplainDataset::seeded());

afterAll(fn () => ExplainDataset::purge());

// The study card is found by its outgoing number: one row through the UNIQUE index (SRS FR-APR-01).
it('looks a study up by outgoing number and year as a constant read of the unique index', function () {
    $row = DB::table('case_studies')->first(['outgoing_number', 'outgoing_year']);
    $sql = 'select id, person_id, outgoing_number, outgoing_year, status from case_studies where outgoing_number = ? and outgoing_year = ? and deleted_at is null limit 1';
    $bindings = [$row->outgoing_number, $row->outgoing_year];

    $this->assertNoFullScan($sql, $bindings);
    $this->assertAccessPath($sql, 'case_studies', 'uq_case_studies_outgoing', ['const'], $bindings);
});

it('locks a study for a transition by primary key', function () {
    $id = DB::table('case_studies')->value('id');
    $sql = 'select id, status from case_studies where id = ? and deleted_at is null limit 1 for update';

    $this->assertAccessPath($sql, 'case_studies', 'PRIMARY', ['const'], [$id]);
});
