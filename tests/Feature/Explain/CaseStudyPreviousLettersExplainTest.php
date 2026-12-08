<?php

use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

beforeEach(fn () => $this->probe = ExplainDataset::seeded()->probe);

afterAll(fn () => ExplainDataset::purge());

it('reads the previous letters of a person through an index, never a full scan', function () {
    $sql = 'select id, person_id, outgoing_number, outgoing_year, person_snapshot, amount, currency, status, letter_date from case_studies where person_id = ? and id < ? and deleted_at is null order by id desc limit 50';
    $bindings = [$this->probe['case_study_person_id'], PHP_INT_MAX];

    $this->assertNoFullScan($sql, $bindings);
    $this->assertUsesIndex($sql, 'idx_case_studies_person_status', $bindings);
});

it('reads the other studies of a person for the disbursement card through an index', function () {
    $sql = 'select id, person_id, outgoing_number, outgoing_year, person_snapshot, amount, currency, status, letter_date from case_studies where person_id = ? and id != ? and deleted_at is null order by id desc limit 50';
    $bindings = [$this->probe['case_study_person_id'], 0];

    $this->assertNoFullScan($sql, $bindings);
    $this->assertUsesIndex($sql, 'idx_case_studies_person_status', $bindings);
});
