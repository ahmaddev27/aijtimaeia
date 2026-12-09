<?php

use App\Enums\IntakeTicketDisplayStatus;
use App\Enums\SearchType;
use App\Repositories\Contracts\IntakeTicketAuditRepository;
use App\Repositories\Eloquent\EloquentIntakeTicketRepository;
use App\Services\Intake\IntakeTicketFilters;
use App\Services\Search\SearchQuery;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

beforeEach(function () {
    ExplainDataset::seeded();
    DB::table('intake_tickets')->delete();
    $this->governorate = (int) DB::table('governorates')->min('id');
    $this->person = (int) DB::table('persons')->min('id');
    $this->user = (int) DB::table('users')->min('id');
    $rows = [];

    foreach (DB::table('governorates')->pluck('id') as $governorate) {
        foreach (range(0, 2) as $month) {
            foreach (range(1, 30) as $n) {
                $hash = hash('sha256', "history-explain-{$governorate}-{$month}-{$n}");
                $used = $n % 3 === 0;
                $rows[] = [
                    'governorate_id' => $governorate, 'period' => CarbonImmutable::parse('2030-01-01')->addMonths($month)->toDateString(),
                    'code_hmac' => $hash, 'active_code_hmac' => $used ? null : $hash, 'code_encrypted' => 'x', 'expires_at' => '2040-01-01 00:00:00',
                    'status' => $used ? 'used' : 'active', 'used_at' => $used ? '2030-02-01 10:00:00' : null, 'used_person_id' => $used ? $this->person : null,
                    'created_by' => $this->user, 'created_at' => now(), 'updated_at' => now(),
                ];
            }
        }
    }

    foreach (array_chunk($rows, 500) as $chunk) {
        DB::table('intake_tickets')->insert($chunk);
    }
    DB::statement('ANALYZE TABLE intake_tickets');
});

afterEach(fn () => DB::table('intake_tickets')->delete());

afterAll(fn () => ExplainDataset::purge());

/** The statement of the list, built by the real repository for the given filter arguments. */
function historyQuery(int $governorate, array $named): Builder
{
    $filters = new IntakeTicketFilters(CarbonImmutable::parse('2030-02-01'), $governorate, ...$named);

    return app(EloquentIntakeTicketRepository::class)->narrowed($filters, CarbonImmutable::now(), null);
}

it('serves each new ticket filter by an index and never a full scan', function (string $case) {
    $named = match ($case) {
        'created by' => ['createdBy' => $this->user],
        'used period' => ['usedFrom' => '2030-02-01', 'usedTo' => '2030-02-28'],
        'used status and period' => ['status' => IntakeTicketDisplayStatus::Used, 'usedFrom' => '2030-02-01'],
        'person by national id' => ['person' => new SearchQuery(SearchType::NationalId, '123456789')],
        'everything together' => ['createdBy' => $this->user, 'usedFrom' => '2030-02-01', 'usedTo' => '2030-02-28', 'person' => new SearchQuery(SearchType::NationalId, '123456789')],
    };

    $query = historyQuery($this->governorate, $named)->orderByDesc('id');

    $this->assertNoFullScan($query);
    foreach (DB::select('EXPLAIN '.$query->toSql(), $query->getBindings()) as $row) {
        if ($row->table === 'intake_tickets') {
            expect($row->key)->not->toBeNull();
        }
    }
})->with(['created by', 'used period', 'used status and period', 'person by national id', 'everything together']);

it('serves the person name filter through the persons FULLTEXT or name index, not a scan of the tickets', function () {
    $query = historyQuery($this->governorate, ['person' => new SearchQuery(SearchType::Name, 'محمد')]);

    $this->assertNoFullScan($query);
});

it('reads the audit entries of one ticket through the subject index', function () {
    $ticket = (int) DB::table('intake_tickets')->min('id');
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = ['sql' => $query->sql, 'bindings' => $query->bindings];
    });

    app(IntakeTicketAuditRepository::class)->entriesOf($ticket, 100);

    expect($queries)->toHaveCount(1);
    $this->assertNoFullScan($queries[0]['sql'], $queries[0]['bindings']);
    $this->assertUsesIndex($queries[0]['sql'], 'idx_activity_log_subject', $queries[0]['bindings']);
});
