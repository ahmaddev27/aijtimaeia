<?php

use App\Models\Governorate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExplainAssertions;

uses(RefreshDatabase::class, ExplainAssertions::class);

// The queries of the letters lists on a table big enough for the optimizer to prefer the indexes.
beforeEach(function () {
    $ids = Governorate::factory()->count(5)->create()->pluck('id')->all();
    $this->governorateId = $ids[0];
    $now = now();

    foreach (array_chunk(range(1, 3000), 500) as $chunk) {
        DB::table('governorate_letters')->insert(array_map(fn (int $i): array => [
            'governorate_id' => $ids[$i % 5], 'letter_number' => $i, 'letter_year' => 2030, 'letter_date' => '2030-01-01',
            'governorate_name' => 'محافظة', 'account_name' => 'حساب', 'requests_count' => 1, 'snapshot' => '[]',
            'opened_at' => $i % 50 === 0 ? null : $now, 'created_at' => $now->copy()->subMinutes($i), 'updated_at' => $now,
        ], $chunk));
    }

    DB::statement('ANALYZE TABLE governorate_letters');
});

it('lists the letters of one governorate newest first by index', function () {
    $sql = 'select id from governorate_letters where governorate_id = ? order by created_at desc, id desc limit 20';

    $this->assertNoFullScan($sql, [$this->governorateId]);
    $this->assertUsesIndex($sql, 'idx_governorate_letters_gov_created', [$this->governorateId]);
});

it('lists the letters of every governorate newest first by index', function () {
    $sql = 'select id from governorate_letters order by created_at desc, id desc limit 20';

    $this->assertNoFullScan($sql);
    $this->assertUsesIndex($sql, 'idx_governorate_letters_created');
});

it('counts the unopened letters through the opened index', function () {
    $sql = 'select count(*) from governorate_letters where opened_at is null';

    $this->assertNoFullScan($sql);
    $this->assertUsesIndex($sql, 'idx_governorate_letters_opened');
});
