<?php

use App\Repositories\Eloquent\EloquentCaseStudyRepository;
use Illuminate\Support\Facades\DB;
use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

// The queries of the studies a sent governorate letter makes (#211).
beforeEach(function () {
    $this->probe = ExplainDataset::seeded()->probe;
    $this->governorateId = (int) DB::table('governorates')->orderBy('id')->value('id');
    DB::table('case_studies')->orderBy('id')->limit(200)->update(['sender_governorate_id' => $this->governorateId, 'status' => 'pending']);
    DB::statement('ANALYZE TABLE case_studies');
});

afterAll(fn () => ExplainDataset::purge());

it('reads the block of numbers a letter was given through the unique outgoing key', function () {
    $number = $this->probe['case_study_number'];
    $sql = 'select id, person_id, outgoing_number from case_studies where outgoing_year = ? and outgoing_number between ? and ? and deleted_at is null order by outgoing_number';

    $this->assertAccessPath($sql, 'case_studies', 'uq_case_studies_outgoing', ['range'], [2026, $number, $number + 5]);
});

it('counts the studies a governorate sent by status through the sender governorate index', function () {
    $sql = 'select count(*) as total from case_studies where sender_governorate_id = ? and status = ? and deleted_at is null';

    $this->assertAccessPath($sql, 'case_studies', 'idx_case_studies_sender_governorate_status', ['ref'], [$this->governorateId, 'pending']);
});

it('keeps the request to study key unique, so one request makes one study', function () {
    expect((int) DB::selectOne("select non_unique as is_shared from information_schema.statistics where table_schema = database() and table_name = 'member_requests' and index_name = ?", ['uq_member_requests_case_study'])->is_shared)->toBe(0);
});

it('finds the study each request of a letter made through the letter and processed index', function () {
    $query = app(EloquentCaseStudyRepository::class)->linksQuery(1);

    $this->assertAccessPath($query, 'member_requests', 'idx_member_requests_letter_processed', ['ref']);
});
