<?php

use App\Enums\CaseStudySenderType;
use App\Enums\CaseStudyStatus;
use App\Enums\ListDateBasis;
use App\Repositories\Eloquent\EloquentCaseStudyListRepository;
use App\Services\CaseStudies\CaseStudyListFilters;
use Carbon\CarbonImmutable;
use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

// The queries of the case-study list (Q8, Q10b, Q10c, Q10d), built by the repository the screen uses, on the shared volume.
beforeEach(function () {
    $this->probe = ExplainDataset::seeded()->probe;
    $this->repository = app(EloquentCaseStudyListRepository::class);
});

afterAll(fn () => ExplainDataset::purge());

it('Q8: finds a study by outgoing number and year with a const access', function () {
    $filters = new CaseStudyListFilters(outgoingNumber: $this->probe['case_study_number'], outgoingYear: 2026);

    $this->assertAccessPath($this->repository->query($filters, 'letter_date', 'desc'), 'case_studies', 'uq_case_studies_outgoing', ['const']);
});

it('Q8: an outgoing number alone is bound to one year, so it still uses the unique key', function () {
    // The year bound by default is the current one; the probe study is of 2026.
    $this->travelTo(CarbonImmutable::parse('2026-06-15'));
    $filters = new CaseStudyListFilters(outgoingNumber: $this->probe['case_study_number']);

    $this->assertAccessPath($this->repository->matching($filters)->select('id'), 'case_studies', 'uq_case_studies_outgoing', ['const', 'ref']);
});

it('Q10b: governorate, status and period use the three-column index', function () {
    $filters = new CaseStudyListFilters(
        status: CaseStudyStatus::Pending,
        dateFrom: CarbonImmutable::now()->startOfYear(),
        dateTo: CarbonImmutable::now()->endOfYear(),
        governorateId: $this->probe['case_study_governorate_id'],
    );

    $this->assertAccessPath($this->repository->query($filters, 'letter_date', 'desc'), 'case_studies', 'idx_case_studies_gov_status_date', ['range', 'ref']);
});

it('Q10c: the creator filter (and the page count behind it) uses the creator index', function () {
    $filters = new CaseStudyListFilters(creatorId: $this->probe['case_study_user_id']);

    $this->assertAccessPath($this->repository->matching($filters)->select('id'), 'case_studies', 'idx_case_studies_created_by', ['ref']);
    $this->assertNoFullScan($this->repository->query($filters, 'letter_date', 'desc'));
});

it('Q10f: the sender filters (a committee, and other) use their own indexes', function () {
    $committee = new CaseStudyListFilters(senderCommitteeId: $this->probe['case_study_sender_committee_id']);
    $other = new CaseStudyListFilters(senderType: CaseStudySenderType::Other);

    $this->assertAccessPath($this->repository->matching($committee)->select('id'), 'case_studies', 'idx_case_studies_sender_committee', ['ref']);
    $this->assertNoFullScan($this->repository->query($committee, 'letter_date', 'desc'));
    $this->assertAccessPath($this->repository->matching($other)->select('id'), 'case_studies', 'idx_case_studies_sender_type', ['ref']);
    $this->assertNoFullScan($this->repository->query($other, 'letter_date', 'desc'));
});

it('Q10d: a period alone uses the letter_date index', function () {
    $filters = new CaseStudyListFilters(
        dateFrom: CarbonImmutable::now()->startOfYear()->addDays(10),
        dateTo: CarbonImmutable::now()->startOfYear()->addDays(20),
    );

    $this->assertAccessPath($this->repository->query($filters, 'letter_date', 'desc'), 'case_studies', 'idx_case_studies_letter_date', ['range']);
});

it('the unfiltered first page reads the letter_date index without a full scan', function () {
    $query = $this->repository->query(new CaseStudyListFilters, 'letter_date', 'desc')->limit(50);

    $this->assertNoFullScan($query);
    $this->assertUsesIndex($query, 'idx_case_studies_letter_date');
});

it('the studies of a person use the person and status index prefix', function () {
    $sql = 'select id from case_studies where person_id = ? and deleted_at is null order by letter_date desc, id desc limit 50';

    $this->assertAccessPath($sql, 'case_studies', 'idx_case_studies_person_status', ['ref'], [$this->probe['case_study_person_id']]);
});

// The dashboard cards open this list on the column they count by, so each basis needs its own index.
it('Q10e: a period on the creation, disbursement or rejection instant uses the index of its own column', function (ListDateBasis $basis, string $index) {
    $filters = new CaseStudyListFilters(
        dateFrom: CarbonImmutable::now()->startOfYear()->addDays(10),
        dateTo: CarbonImmutable::now()->startOfYear()->addDays(20),
        dateBasis: $basis,
    );

    $this->assertUsesIndex($this->repository->matching($filters)->select('id'), $index);
    $this->assertNoFullScan($this->repository->query($filters, 'letter_date', 'desc'));

    // The dashboard link adds the status next to the basis.
    $withStatus = new CaseStudyListFilters(
        status: $basis === ListDateBasis::RejectedAt ? CaseStudyStatus::Rejected : CaseStudyStatus::Disbursed,
        dateFrom: $filters->dateFrom,
        dateTo: $filters->dateTo,
        dateBasis: $basis,
    );
    $this->assertNoFullScan($this->repository->matching($withStatus)->select('id'));
    $this->assertNoFullScan($this->repository->query($withStatus, 'letter_date', 'desc'));
})->with([
    'created' => [ListDateBasis::CreatedAt, 'idx_case_studies_created_at'],
    'disbursed' => [ListDateBasis::DisbursedAt, 'idx_case_studies_disbursed_at'],
    'rejected' => [ListDateBasis::RejectedAt, 'idx_case_studies_rejected_at'],
]);

// The search box of the list (#371): the persons search picks the people, case_studies is then read by person.
it('Q10g: a name search reads persons through the fulltext index, for the rows and for the count', function () {
    $filters = new CaseStudyListFilters(search: $this->probe['name_word']);

    foreach ([$this->repository->query($filters, 'letter_date', 'desc'), $this->repository->matching($filters)->select('id')] as $query) {
        $this->assertNoFullScan($query);
        $this->assertUsesIndex($query, 'ft_persons_names');
    }
});

it('Q10g: a national id search reads persons by the unique key, for the rows and for the count', function () {
    $filters = new CaseStudyListFilters(search: $this->probe['national_id']);

    foreach ([$this->repository->query($filters, 'letter_date', 'desc'), $this->repository->matching($filters)->select('id')] as $query) {
        $this->assertNoFullScan($query);
        $this->assertUsesIndex($query, 'uq_persons_national_id');
    }
});

it('Q10g: a name search combined with status and governorate still avoids a full scan', function () {
    $filters = new CaseStudyListFilters(
        status: CaseStudyStatus::Pending,
        governorateId: $this->probe['case_study_governorate_id'],
        search: $this->probe['name_word'],
    );

    $this->assertNoFullScan($this->repository->query($filters, 'letter_date', 'desc'));
    $this->assertNoFullScan($this->repository->matching($filters)->select('id'));
});
