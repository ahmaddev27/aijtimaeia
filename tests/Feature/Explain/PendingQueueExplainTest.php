<?php

use App\Enums\Currency;
use App\Repositories\Eloquent\EloquentPendingCaseStudyRepository;
use App\Services\CaseStudies\PendingQueueFilters;
use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

// The queue (FR-APR-06) on the shared large dataset, built by the repository itself so a change to the screen's or
// the export's statement shows up here: the ordering index must serve every filter combination without a filesort.
beforeEach(function () {
    $this->probe = ExplainDataset::seeded()->probe;
    $this->repository = app(EloquentPendingCaseStudyRepository::class);
});

afterAll(fn () => ExplainDataset::purge());

/** @return array<string, array{0: PendingQueueFilters}> */
dataset('pending filters', function () {
    return [
        'no filter' => [fn () => new PendingQueueFilters],
        'governorate' => [fn () => new PendingQueueFilters(governorateId: 3)],
        'currency' => [fn () => new PendingQueueFilters(currency: Currency::Ils)],
        'creator' => [fn () => new PendingQueueFilters(createdBy: 1)],
        'period' => [fn () => new PendingQueueFilters(from: '2020-01-01', to: '2099-01-01')],
        'all together' => [fn () => new PendingQueueFilters(3, Currency::Usd, 1, '2020-01-01', '2099-01-01')],
    ];
});

it('serves the page ids from idx_case_studies_status_created, in order, with no filesort', function (Closure $make) {
    $query = $this->repository->idsQuery($make(), 0, 100);

    $this->assertAccessPath($query, 'case_studies', 'idx_case_studies_status_created', ['ref', 'range']);
    foreach ($this->explainRows($query, []) as $row) {
        expect((string) ($row->Extra ?? ''))->not->toContain('filesort')->not->toContain('temporary');
    }
})->with('pending filters');

it('serves a far page the same way: only ids are read for the skipped rows', function () {
    $query = $this->repository->idsQuery(new PendingQueueFilters, 3000, 100);

    $this->assertAccessPath($query, 'case_studies', 'idx_case_studies_status_created', ['ref', 'range']);
    expect((string) ($this->explainRows($query, [])[0]->Extra ?? ''))->not->toContain('filesort');
});

it('serves the export batches from the same index, after a position, with no filesort', function (Closure $make) {
    $query = $this->repository->batchQuery($make(), [now()->subYear()->format('Y-m-d H:i:s'), 10], 1000);

    $this->assertAccessPath($query, 'case_studies', 'idx_case_studies_status_created', ['ref', 'range']);
    expect((string) ($this->explainRows($query, [])[0]->Extra ?? ''))->not->toContain('filesort');
})->with('pending filters');

it('counts the queue through an index, never a full scan', function () {
    $this->assertNoFullScan('select count(*) from case_studies where status = ? and deleted_at is null', ['pending']);
});
