<?php

use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

beforeEach(fn () => $this->probe = ExplainDataset::seeded()->probe);

afterAll(fn () => ExplainDataset::purge());

// «صرف جديد» (#337) counts the person's disbursed studies, plainly for the page and with a lock inside the transaction.
it('counts the disbursed studies of a person through the person and status index', function (string $lock) {
    $sql = 'select count(*) as aggregate from case_studies where person_id = ? and status = ? and deleted_at is null'.$lock;
    $bindings = [$this->probe['case_study_person_id'], 'disbursed'];

    $this->assertNoFullScan($sql, $bindings);
    $this->assertUsesIndex($sql, 'idx_case_studies_person_status', $bindings);
})->with(['plain' => '', 'locked' => ' for update']);

// The public link refuses a person who already has a study: one read per check of a ticket.
it('checks whether a person has a case study through the person and status index', function () {
    $sql = 'select exists(select * from case_studies where person_id = ? and deleted_at is null) as `exists`';
    $bindings = [$this->probe['case_study_person_id']];

    $this->assertNoFullScan($sql, $bindings);
    $this->assertUsesIndex($sql, 'idx_case_studies_person_status', $bindings);
});
