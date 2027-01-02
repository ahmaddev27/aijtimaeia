<?php

use App\Enums\MartyrLinkStatus;
use App\Repositories\Contracts\MartyrRepository;
use App\Repositories\Contracts\MartyrUpdateRepository;
use App\Services\Martyrs\MartyrFilters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExplainAssertions;
use Tests\Support\FakeNationalId;

uses(RefreshDatabase::class, ExplainAssertions::class);

// Tables big enough for the optimizer to prefer the indexes.
beforeEach(function () {
    $now = now()->toDateTimeString();
    $rows = [];
    for ($i = 1; $i <= 2000; $i++) {
        $rows[] = [
            'national_id' => FakeNationalId::withChecksum(), 'full_name' => "اسم تجريبي {$i}", 'search_name' => "اسم تجريبي {$i}",
            'link_status' => $i % 20 === 0 ? 'pending' : 'open', 'created_at' => $now, 'updated_at' => $now,
        ];
    }
    DB::table('martyrs')->insert($rows);
    $ids = DB::table('martyrs')->where('link_status', 'pending')->pluck('id')->all();
    DB::table('martyr_updates')->insert(array_map(fn (int $id): array => [
        'martyr_id' => $id, 'status' => 'pending', 'data' => '{}', 'created_at' => $now, 'updated_at' => $now,
    ], $ids));
    DB::statement('ANALYZE TABLE martyrs, martyr_updates');

    $this->martyrId = $ids[0];
    $this->nationalId = (string) DB::table('martyrs')->where('id', $ids[0])->value('national_id');
});

it('looks a martyr up by national id through the unique index', function () {
    $queries = $this->sentQueries(fn () => app(MartyrRepository::class)->findByNationalId($this->nationalId));

    $this->assertUsesIndex($queries[0]['query'], 'uq_martyrs_national_id', $queries[0]['bindings']);
});

it('lists one status through the status index', function () {
    $queries = $this->sentQueries(fn () => app(MartyrRepository::class)->paginate(new MartyrFilters(linkStatus: MartyrLinkStatus::Pending), 25));

    $this->assertUsesIndex($queries[0]['query'], 'idx_martyrs_status_id', $queries[0]['bindings']);
    $this->assertUsesIndex($queries[1]['query'], 'idx_martyrs_status_id', $queries[1]['bindings']);
});

it('reads the pending update of a martyr through its unique index', function () {
    $queries = $this->sentQueries(fn () => app(MartyrUpdateRepository::class)->pendingFor($this->martyrId));

    $this->assertUsesIndex($queries[0]['query'], 'uq_martyr_updates_martyr', $queries[0]['bindings']);
});
