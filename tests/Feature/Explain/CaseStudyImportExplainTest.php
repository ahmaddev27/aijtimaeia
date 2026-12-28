<?php

use App\Repositories\Eloquent\EloquentCaseStudyImportRepository;
use App\Repositories\Eloquent\EloquentCaseStudyListRepository;
use App\Services\Budgets\BudgetMonth;
use App\Services\CaseStudies\CaseStudyListFilters;
use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

// The queries of the Excel import (issue #253): the list filter by import, and what the import reads once for the whole file.
beforeEach(function () {
    $this->probe = ExplainDataset::seeded()->probe;
});

afterAll(fn () => ExplainDataset::purge());

it('Q10g: the import filter of the list uses the import index', function () {
    $filters = new CaseStudyListFilters(importId: $this->probe['case_study_import_id']);
    $repository = app(EloquentCaseStudyListRepository::class);

    $this->assertAccessPath($repository->matching($filters)->select('id'), 'case_studies', 'idx_case_studies_import', ['ref']);
    $this->assertNoFullScan($repository->query($filters, 'letter_date', 'desc'));
});

it('Q10h: the people of the file are read with one query on the national id key', function () {
    $query = app(EloquentCaseStudyImportRepository::class)->personsQuery([$this->probe['national_id'], 'x'.$this->probe['national_id']]);

    $this->assertAccessPath($query, 'persons', 'uq_persons_national_id', ['range', 'const', 'ref']);
});

it('Q10h2: the people whose id is kept only as typed are read through the id status index', function () {
    $query = app(EloquentCaseStudyImportRepository::class)->uncheckedIdsQuery(['x', 'y']);

    $this->assertAccessPath($query, 'persons', 'idx_persons_id_status', ['ref']);
});

it('Q10i: the studies of those people are counted with one grouped query on the person and status index', function () {
    $query = app(EloquentCaseStudyImportRepository::class)->studyCountsQuery([$this->probe['case_study_person_id'], 1, 2]);

    $this->assertAccessPath($query, 'case_studies', 'idx_case_studies_person_status', ['range', 'ref']);
});

it('Q10i2: the people who already have a study in the month are found with one query through their own studies', function () {
    $query = app(EloquentCaseStudyImportRepository::class)->studiesInMonthQuery([$this->probe['case_study_person_id'], 1, 2], BudgetMonth::current());

    $this->assertAccessPath($query, 'case_studies', 'idx_case_studies_person_status', ['range', 'ref']);
});

it('Q10j: a file already imported is found by its hash through the unique key', function () {
    $sql = 'select id, file_sha256, rows_count, created_at from case_study_imports where file_sha256 = ? limit 1';

    $this->assertAccessPath($sql, 'case_study_imports', 'uq_case_study_imports_file_sha256', ['const'], [$this->probe['case_study_import_hash']]);
});

it('Q10k: the imports of a user are found through the user index', function () {
    $sql = 'select id from case_study_imports where user_id = ?';

    $this->assertAccessPath($sql, 'case_study_imports', 'idx_case_study_imports_user', ['ref'], [$this->probe['case_study_import_user_id']]);
});
