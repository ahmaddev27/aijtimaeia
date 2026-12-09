<?php

use App\Models\Governorate;
use App\Repositories\Contracts\GovernorateHomeRepository;
use App\Services\Budgets\BudgetMonth;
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

it('counts the letters of one governorate in a window through the governorate and creation index', function () {
    $sql = 'select count(*) as letters, coalesce(sum(requests_count), 0) as requests from governorate_letters where governorate_id = ? and created_at >= ? and created_at < ?';
    $bindings = [$this->governorateId, now()->subHours(6)->toDateTimeString(), now()->toDateTimeString()];

    $this->assertNoFullScan($sql, $bindings);
    $this->assertUsesIndex($sql, 'idx_governorate_letters_gov_created', $bindings);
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

it('explains the home page letter totals as the repository sends them, through an index that starts with the governorate', function () {
    $month = new BudgetMonth(now()->year, now()->month);
    $sent = $this->sentQueries(fn () => app(GovernorateHomeRepository::class)->letterTotals($this->governorateId, $month));

    expect($sent)->toHaveCount(1);
    $this->assertNoFullScan($sent[0]['query'], $sent[0]['bindings']);
    // The month here holds every letter of the table, so the optimizer may also take the unique (governorate, number) key; both lead with the governorate.
    $keys = array_map(fn (object $row): ?string => $row->key ?? null, $this->explainRows($sent[0]['query'], $sent[0]['bindings']));
    expect(array_intersect($keys, ['idx_governorate_letters_gov_created', 'uq_governorate_letters_number']))->not->toBe([]);
});
