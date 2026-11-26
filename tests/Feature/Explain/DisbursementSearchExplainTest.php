<?php

use App\Repositories\Contracts\DisbursementRepository;
use App\Services\Search\SearchQueryClassifier;
use Illuminate\Support\Facades\DB;
use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

// The approval screen finds studies through the persons search conditions, so both tables must be read by index.
beforeEach(function () {
    $this->probe = ExplainDataset::seeded()->probe;
});

afterAll(fn () => ExplainDataset::purge());

/**
 * Runs the repository search and returns every statement it sent on case_studies, as [sql, bindings].
 *
 * @return list<array{0: string, 1: array<int, mixed>}>
 */
function approvalStatements(string $input): array
{
    $query = app(SearchQueryClassifier::class)->classify($input);
    $captured = [];
    DB::listen(function ($executed) use (&$captured) {
        if (str_contains($executed->sql, 'from `case_studies`')) {
            $captured[] = [$executed->sql, $executed->bindings];
        }
    });
    app(DisbursementRepository::class)->searchByPerson($query, 1, 25);

    return $captured;
}

it('finds the studies of a national id without scanning case_studies or persons', function () {
    $statements = approvalStatements($this->probe['national_id']);

    expect($statements)->not->toBeEmpty();
    foreach ($statements as [$sql, $bindings]) {
        $this->assertNoFullScan($sql, $bindings);
    }
});

it('finds the studies of a name through the fulltext index without scanning case_studies', function () {
    $statements = approvalStatements($this->probe['name_word']);

    expect($statements)->not->toBeEmpty();
    foreach ($statements as [$sql, $bindings]) {
        $this->assertNoFullScan($sql, $bindings);
    }
    expect(json_encode(array_map(fn (array $s): array => array_map(
        fn (object $row): ?string => $row->key,
        DB::select('EXPLAIN '.$s[0], $s[1]),
    ), $statements)))->toContain('ft_persons_search_name');
});

it('reads the disbursements of a day by idx_case_studies_disbursed_at, newest first, without a filesort', function () {
    $captured = [];
    DB::listen(function ($executed) use (&$captured) {
        if (str_contains($executed->sql, 'from `case_studies`')) {
            $captured[] = [$executed->sql, $executed->bindings];
        }
    });
    app(DisbursementRepository::class)->disbursedBetween(now()->startOfDay(), now()->endOfDay(), 5);

    expect($captured)->not->toBeEmpty();
    foreach ($captured as [$sql, $bindings]) {
        $this->assertNoFullScan($sql, $bindings);
        foreach (DB::select('EXPLAIN '.$sql, $bindings) as $row) {
            expect((string) ($row->Extra ?? ''))->not->toContain('filesort');
        }
    }
});
