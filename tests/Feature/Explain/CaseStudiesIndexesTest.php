<?php

use App\Repositories\Contracts\DocumentSequenceRepository;
use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

// DATA_MODEL 3.8: one EXPLAIN test per index of case_studies. The volume comes from ExplainDataset.
beforeEach(function () {
    $this->data = ExplainDataset::seeded();
    $this->probe = $this->data->probe;
});

afterAll(fn () => ExplainDataset::purge());

it('finds a study by its outgoing number and year with a const access', function () {
    $sql = 'select id from case_studies where outgoing_number = ? and outgoing_year = ?';

    $this->assertAccessPath($sql, 'case_studies', 'uq_case_studies_outgoing', ['const'], [$this->probe['case_study_number'], 2026]);
});

it('finds a study by the outgoing number alone through the unique key prefix', function () {
    $sql = 'select id from case_studies where outgoing_number = ?';

    $this->assertAccessPath($sql, 'case_studies', 'uq_case_studies_outgoing', ['ref'], [$this->probe['case_study_number']]);
});

it('reads the highest outgoing number of a year from the end of the year and number index', function () {
    $sent = $this->sentQueries(fn () => app(DocumentSequenceRepository::class)->maxOutgoingNumber(2026));
    $query = collect($sent)->first(fn (array $q): bool => str_contains($q['query'], 'max(`outgoing_number`)'));
    $plan = json_encode($this->explainRows($query['query'], $query['bindings']));

    expect($plan)->not->toContain('uq_case_studies_outgoing')
        ->and(str_contains($plan, 'optimized away') || str_contains($plan, 'idx_case_studies_outgoing_year_number'))->toBeTrue();
    expect($plan)->not->toContain('filesort');
});

it('lists the studies of a person and status through the person and status index', function () {
    $sql = 'select id from case_studies where person_id = ? and status = ? and deleted_at is null';

    $this->assertAccessPath($sql, 'case_studies', 'idx_case_studies_person_status', ['ref'], [$this->probe['case_study_person_id'], 'pending']);
});

it('reads the oldest pending studies from the status and creation index without sorting', function () {
    $sql = 'select id from case_studies where status = ? and deleted_at is null order by created_at asc limit 20';

    $this->assertAccessPath($sql, 'case_studies', 'idx_case_studies_status_created', ['ref'], ['pending']);
    expect((string) $this->explainRows($sql, ['pending'])[0]->Extra)->not->toContain('filesort');
});

it('reports by governorate, status and period through the three-column index', function () {
    $sql = 'select id from case_studies where governorate_id = ? and status = ? and letter_date between ? and ? and deleted_at is null';
    $bindings = [$this->probe['case_study_governorate_id'], 'pending', now()->startOfYear()->toDateString(), now()->endOfYear()->toDateString()];

    $this->assertAccessPath($sql, 'case_studies', 'idx_case_studies_gov_status_date', ['range'], $bindings);
});

it('counts disbursements of a period through the disbursed_at index', function () {
    $sql = 'select count(*) from case_studies where disbursed_at >= ? and disbursed_at < ? and deleted_at is null';
    $bindings = [now()->startOfYear()->addDays(10), now()->startOfYear()->addDays(40)];

    $this->assertAccessPath($sql, 'case_studies', 'idx_case_studies_disbursed_at', ['range'], $bindings);
});

it('counts rejections of a period through the rejected_at index', function () {
    $sql = 'select count(*) from case_studies where rejected_at >= ? and rejected_at < ? and deleted_at is null';
    $bindings = [now()->startOfYear()->addDays(10), now()->startOfYear()->addDays(40)];

    $this->assertAccessPath($sql, 'case_studies', 'idx_case_studies_rejected_at', ['range'], $bindings);
});

it('lists the studies of a period alone through the letter_date index', function () {
    $sql = 'select id from case_studies where letter_date between ? and ? and deleted_at is null order by letter_date desc limit 20';
    $bindings = [now()->startOfYear()->addDays(10)->toDateString(), now()->startOfYear()->addDays(20)->toDateString()];

    $this->assertAccessPath($sql, 'case_studies', 'idx_case_studies_letter_date', ['range'], $bindings);
});

it('lists the newest studies from the letter_date index without a full scan', function () {
    $sql = 'select id from case_studies where deleted_at is null order by letter_date desc, id desc limit 20';

    $this->assertNoFullScan($sql);
    $this->assertUsesIndex($sql, 'idx_case_studies_letter_date');
});

it('filters by creator, newest first, through the creator and date index', function () {
    $sql = 'select id from case_studies where created_by = ? and deleted_at is null order by created_at desc limit 20';

    $this->assertAccessPath($sql, 'case_studies', 'idx_case_studies_created_by', ['ref'], [$this->probe['case_study_user_id']]);
});

it('serves the updated_by, disbursed_by and rejected_by foreign keys', function (string $column, string $index) {
    $sql = "select id from case_studies where {$column} = ?";

    $this->assertAccessPath($sql, 'case_studies', $index, ['ref'], [$this->probe['case_study_user_id']]);
})->with([
    ['updated_by', 'idx_case_studies_updated_by'],
    ['disbursed_by', 'idx_case_studies_disbursed_by'],
    ['rejected_by', 'idx_case_studies_rejected_by'],
]);
