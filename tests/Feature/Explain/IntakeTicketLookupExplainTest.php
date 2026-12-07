<?php

use Illuminate\Support\Facades\DB;
use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

beforeEach(function () {
    ExplainDataset::seeded();
    $governorate = DB::table('governorates')->value('id');
    DB::table('intake_tickets')->insert([
        'governorate_id' => $governorate, 'period' => '2030-01-01', 'code_hmac' => str_repeat('a', 64),
        'code_encrypted' => 'x', 'expires_at' => '2030-02-01 00:00:00', 'status' => 'active',
        'created_at' => now(), 'updated_at' => now(),
    ]);
});

afterEach(fn () => DB::table('intake_tickets')->where('period', '2030-01-01')->delete());

afterAll(fn () => ExplainDataset::purge());

// A number typed on the public page is found through the unique hash index: one row, never a scan (FR-INT-04).
it('finds a ticket by the hash of its number as a constant read of the unique index', function () {
    $sql = 'select * from intake_tickets where code_hmac = ? limit 1';
    $bindings = [str_repeat('a', 64)];

    $this->assertNoFullScan($sql, $bindings);
    $this->assertAccessPath($sql, 'intake_tickets', 'uq_intake_tickets_code_hmac', ['const'], $bindings);
});
