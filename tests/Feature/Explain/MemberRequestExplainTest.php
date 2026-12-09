<?php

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
                'ticket_id' => $ticket, 'status' => $statuses[$i % 3], 'full_name' => 'اسم تجريبي',
                'gender' => 'male', 'marital_status' => 'single', 'family_size' => 1, 'housing_type' => 'owned', 'case_description' => 'x', 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    foreach (['intake_tickets', 'member_requests'] as $table) {
        DB::statement("ANALYZE TABLE {$table}");
    }
    $this->probe = DB::table('member_requests')->orderBy('id')->first(['person_id', 'ticket_id', 'governorate_id']);
    $this->nationalId = DB::table('persons')->where('id', $this->probe->person_id)->value('national_id');
});

// The facade is gone by the time afterAll runs, so the rows go after each test; the tickets are referenced, so they go last.
afterEach(function () {
    DB::table('member_requests')->delete();
    DB::table('intake_tickets')->delete();
});

afterAll(fn () => ExplainDataset::purge());

it('checks whether an identity already made a request as a constant read of the unique active-person index', function () {
    $sql = 'select 1 from member_requests where active_person_id = ? limit 1';

    $this->assertNoFullScan($sql, [$this->probe->person_id]);
    $this->assertAccessPath($sql, 'member_requests', 'uq_member_requests_active_person', ['const'], [$this->probe->person_id]);
});

it('checks whether an identity has a link request through the person and source index', function () {
    $sql = 'select 1 from member_requests where person_id = ? and source = ? limit 1';
    $bindings = [$this->probe->person_id, 'link'];

    $this->assertNoFullScan($sql, $bindings);
    $this->assertUsesIndex($sql, 'idx_member_requests_person_source', $bindings);
});

it('finds the people of a file with an open request through the person index, one read for the whole file (#263)', function () {
    $ids = DB::table('member_requests')->orderBy('id')->limit(3)->pluck('person_id')->all();
    $sql = 'select person_id from member_requests where person_id in (?, ?, ?) and (status = ? or (status = ? and letter_id is null))';
    $bindings = [...$ids, 'pending', 'approved'];

    $this->assertNoFullScan($sql, $bindings);
    $this->assertUsesIndex($sql, 'idx_member_requests_person_source', $bindings);
});

it('finds the people of a file inside the governorate through the unique national id index, one read for the whole file (#263)', function () {
    $sql = 'select id from persons where national_id in (?, ?) and governorate_id = ? and deleted_at is null';
    $bindings = [$this->nationalId, strrev($this->nationalId), $this->probe->governorate_id];

    $this->assertNoFullScan($sql, $bindings);
    $this->assertUsesIndex($sql, 'uq_persons_national_id', $bindings);
});

it('finds the request of a ticket through the unique ticket index', function () {
    $sql = 'select id from member_requests where ticket_id = ?';

    $this->assertAccessPath($sql, 'member_requests', 'uq_member_requests_ticket', ['const'], [$this->probe->ticket_id]);
});

it('lists the requests of one governorate and status newest first by index', function () {
    $sql = 'select id from member_requests where governorate_id = ? and status = ? order by created_at desc limit 25';
    $bindings = [$this->probe->governorate_id, 'pending'];

    $this->assertNoFullScan($sql, $bindings);
    $this->assertUsesIndex($sql, 'idx_member_requests_gov_status_created', $bindings);
});

it('lists the approved requests of a governorate that are in no letter newest first, a page of the letter selection, by index', function () {
    $sql = 'select id from member_requests where governorate_id = ? and status = ? and letter_id is null order by created_at desc, id desc limit 25 offset 25';
    $bindings = [$this->probe->governorate_id, 'approved'];

    $this->assertNoFullScan($sql, $bindings);
    $this->assertUsesIndex($sql, 'idx_member_requests_gov_status_created', $bindings);
});

it('counts the selectable requests of a governorate without a full scan', function () {
    $sql = 'select count(*) as aggregate from member_requests where governorate_id = ? and status = ? and letter_id is null';

    $this->assertNoFullScan($sql, [$this->probe->governorate_id, 'approved']);
});

it('narrows the selectable requests by a name word without a full scan', function () {
    $sql = 'select id from member_requests where governorate_id = ? and status = ? and letter_id is null and match(search_name) against (? in boolean mode) order by created_at desc, id desc limit 25';

    $this->assertNoFullScan($sql, [$this->probe->governorate_id, 'approved', '+محمود*']);
});

it('lists the requests of a status across governorates newest first by index', function () {
    $sql = 'select id from member_requests where status = ? order by created_at desc limit 25';

    $this->assertNoFullScan($sql, ['pending']);
    $this->assertUsesIndex($sql, 'idx_member_requests_status_created', ['pending']);
});

it('finds the person of a typed national id inside the ticket governorate through the unique national id index', function () {
    $sql = 'select id from persons where national_id = ? and governorate_id = ? and deleted_at is null limit 1';
    $bindings = [$this->nationalId, $this->probe->governorate_id];

    $this->assertNoFullScan($sql, $bindings);
    $this->assertUsesIndex($sql, 'uq_persons_national_id', $bindings);
});

it('checks that a person belongs to the governorate through the primary key', function () {
    $sql = 'select 1 from persons where id = ? and governorate_id = ? and deleted_at is null limit 1';

    $this->assertAccessPath($sql, 'persons', 'PRIMARY', ['const'], [$this->probe->person_id, $this->probe->governorate_id]);
});
