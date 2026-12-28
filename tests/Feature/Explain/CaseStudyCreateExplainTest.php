<?php

use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

beforeEach(fn () => $this->probe = ExplainDataset::seeded()->probe);

afterAll(fn () => ExplainDataset::purge());

it('looks a person up by national id through the unique key', function () {
    $sql = 'select id, national_id, national_id_raw, id_status, full_name, gender, birth_date, marital_status, address, phone_primary, governorate_id, sector_id, region_id, org_task_id, deleted_at from persons where national_id = ?';

    $this->assertAccessPath($sql, 'persons', 'uq_persons_national_id', ['const'], [$this->probe['national_id']]);
});

it('reads the pending studies of a person through the person and status index', function () {
    $sql = 'select id, person_id, outgoing_number, outgoing_year, person_snapshot, amount, currency, status, letter_date from case_studies where person_id = ? and status = ? and deleted_at is null order by id desc limit 20';
    $bindings = [$this->probe['case_study_person_id'], 'pending'];

    $this->assertNoFullScan($sql, $bindings);
    $this->assertUsesIndex($sql, 'idx_case_studies_person_status', $bindings);
});

it('finds an id kept as typed through the id status index', function () {
    $sql = 'select * from persons where id_status = ? and national_id_raw = ? order by deleted_at, id limit 1';
    $bindings = ['invalid_checksum', 'x'];

    $this->assertNoFullScan($sql, $bindings);
    $this->assertUsesIndex($sql, 'idx_persons_id_status', $bindings);
});

it('finds the ids of one governorate kept as typed without a full scan', function () {
    $sql = 'select id from persons where id_status = ? and national_id_raw in (?, ?) and governorate_id = ? and deleted_at is null order by id';

    $this->assertNoFullScan($sql, ['invalid_checksum', 'x', 'y', 1]);
});
