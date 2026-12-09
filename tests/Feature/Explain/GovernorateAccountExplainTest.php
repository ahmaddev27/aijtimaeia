<?php

use App\Enums\MemberRequestSource;
use App\Enums\MemberRequestStatus;
use App\Repositories\Contracts\GovernorateHomeRepository;
use App\Repositories\Contracts\MemberRequestRepository;
use App\Services\Budgets\BudgetMonth;
use App\Services\Governorate\MemberRequestFilters;
use Illuminate\Support\Facades\DB;
use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

beforeEach(function () {
    ExplainDataset::seeded();
    DB::table('member_requests')->delete();
    DB::table('intake_tickets')->delete();
    $people = DB::table('persons')->orderBy('id')->limit(1200)->get(['id', 'governorate_id']);
    $now = now();
    $statuses = ['pending', 'approved', 'rejected'];

    foreach ($people->chunk(300) as $chunk) {
        foreach ($chunk as $i => $person) {
            $hash = hash('sha256', "member-request-explain-{$person->id}");
            $ticket = DB::table('intake_tickets')->insertGetId([
                'governorate_id' => $person->governorate_id, 'period' => '2030-01-01', 'code_hmac' => $hash,
                'active_code_hmac' => null, 'code_encrypted' => 'x', 'expires_at' => '2040-01-01 00:00:00',
                'status' => 'used', 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('member_requests')->insert([
                'governorate_id' => $person->governorate_id, 'person_id' => $person->id, 'active_person_id' => $person->id,
                'ticket_id' => $ticket, 'status' => $statuses[$i % 3], 'full_name' => "اسم تجريبي {$person->id}", 'search_name' => "اسم تجريبي {$person->id}",
                'gender' => 'male', 'marital_status' => 'single', 'family_size' => 1, 'housing_type' => 'owned', 'case_description' => 'x', 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    foreach (['intake_tickets', 'member_requests'] as $table) {
        DB::statement("ANALYZE TABLE {$table}");
    }
    $this->probe = DB::table('member_requests')->orderBy('id')->first(['id', 'person_id', 'ticket_id', 'governorate_id']);
    $this->nationalId = DB::table('persons')->where('id', $this->probe->person_id)->value('national_id');
});

// The facade is gone by the time afterAll runs, so the rows go after each test; the tickets are referenced, so they go last.
afterEach(function () {
    DB::table('member_requests')->delete();
    DB::table('intake_tickets')->delete();
});

afterAll(fn () => ExplainDataset::purge());

it('lists the portal page of one governorate newest first through the governorate and date index', function () {
    $sql = 'select id from member_requests where governorate_id = ? order by created_at desc, id desc limit 20';
    $bindings = [$this->probe->governorate_id];

    $this->assertNoFullScan($sql, $bindings);
    $this->assertUsesIndex($sql, 'idx_member_requests_gov_created', $bindings);
});

it('filters the portal page by status through an index of the governorate', function () {
    $sql = 'select id from member_requests where governorate_id = ? and status = ? order by created_at desc, id desc limit 20';
    $bindings = [$this->probe->governorate_id, 'pending'];

    $this->assertNoFullScan($sql, $bindings);
});

it('filters the portal page by period through the governorate and date index', function () {
    $sql = 'select id from member_requests where governorate_id = ? and created_at >= ? and created_at < ? order by created_at desc, id desc limit 20';
    $bindings = [$this->probe->governorate_id, now()->subDay()->toDateTimeString(), now()->addDay()->toDateTimeString()];

    $this->assertNoFullScan($sql, $bindings);
    // Either index of the governorate serves it; which one wins is the optimizer's choice on the data at hand.
    $keys = array_map(fn (object $row): ?string => $row->key ?? null, $this->explainRows($sql, $bindings));
    expect(array_intersect($keys, ['idx_member_requests_gov_created', 'idx_member_requests_gov_status_created']))->not->toBe([]);
});

it('counts the requests of a governorate in a month by source and status through an index of the governorate', function () {
    $sql = 'select source, status, count(*) as total from member_requests where governorate_id = ? and created_at >= ? and created_at < ? group by source, status';
    $bindings = [$this->probe->governorate_id, now()->subDay()->toDateTimeString(), now()->addDay()->toDateTimeString()];

    $this->assertNoFullScan($sql, $bindings);
    $keys = array_map(fn (object $row): ?string => $row->key ?? null, $this->explainRows($sql, $bindings));
    expect(array_intersect($keys, ['idx_member_requests_gov_created', 'idx_member_requests_gov_status_created']))->not->toBe([]);
});

it('searches the portal name through the fulltext index of the requests', function () {
    $sql = 'select id from member_requests where governorate_id = ? and match(search_name) against(? in boolean mode) order by created_at desc, id desc limit 20';
    $bindings = [$this->probe->governorate_id, '+اسم*'];
    $rows = array_values(array_filter($this->explainRows($sql, $bindings), fn ($row) => $row->table === 'member_requests'));

    expect(array_column($rows, 'type'))->not->toContain('ALL');
});

it('shows a request of the governorate by its primary key', function () {
    $sql = 'select * from member_requests where governorate_id = ? and id = ? limit 1';

    $this->assertAccessPath($sql, 'member_requests', 'PRIMARY', ['const'], [$this->probe->governorate_id, $this->probe->id]);
});

it('finds the still open requests of a letter through the letter and processed index', function () {
    $sql = 'select count(*) from member_requests where letter_id = ? and processed_at is null';

    $this->assertAccessPath($sql, 'member_requests', 'idx_member_requests_letter_processed', ['ref'], [1]);
});

it('reads the approved requests of a governorate that are in no letter through the governorate and status index', function () {
    $sql = "select id from member_requests where governorate_id = ? and status = 'approved' and letter_id is null order by created_at desc, id desc limit 300";
    $bindings = [$this->probe->governorate_id];

    $this->assertNoFullScan($sql, $bindings);
    $this->assertUsesIndex($sql, 'idx_member_requests_gov_status_created', $bindings);
});

// The queries of the governorate home page and of the list its numbers open (#281), explained as the repositories send them.
it('explains the home page request counts as the repository sends them, through an index of the governorate', function () {
    $month = new BudgetMonth(now()->year, now()->month);
    $sent = $this->sentQueries(fn () => app(GovernorateHomeRepository::class)->requestGroups($this->probe->governorate_id, $month));

    expect($sent)->toHaveCount(1);
    $this->assertNoFullScan($sent[0]['query'], $sent[0]['bindings']);
    $keys = array_map(fn (object $row): ?string => $row->key ?? null, $this->explainRows($sent[0]['query'], $sent[0]['bindings']));
    expect(array_intersect($keys, ['idx_member_requests_gov_created', 'idx_member_requests_gov_status_created']))->not->toBe([]);
});

it('explains the source-filtered request list and its count as the repository sends them, through an index of the governorate', function () {
    $filters = new MemberRequestFilters(status: MemberRequestStatus::Pending, dateFrom: now()->subDay()->toDateString(), dateTo: now()->addDay()->toDateString(), source: MemberRequestSource::Link);
    $sent = $this->sentQueries(fn () => app(MemberRequestRepository::class)->paginateForGovernorate($this->probe->governorate_id, $filters, 20));

    expect($sent)->not->toBeEmpty();
    foreach ($sent as $statement) {
        $this->assertNoFullScan($statement['query'], $statement['bindings']);
        $keys = array_map(fn (object $row): ?string => $row->key ?? null, $this->explainRows($statement['query'], $statement['bindings']));
        expect(array_intersect($keys, ['idx_member_requests_gov_created', 'idx_member_requests_gov_status_created']))->not->toBe([]);
    }
});
