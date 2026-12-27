<?php

use App\Enums\SavedListWaitReason;
use App\Repositories\Contracts\SavedListRepository;
use App\Support\ArabicNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExplainAssertions;

uses(RefreshDatabase::class, ExplainAssertions::class);

// Q31 to Q38 of DATA_MODEL 7.1: 500 lists of 20 rows, one row in ten waiting, one person in a hundred deleted.
beforeEach(function () {
    $now = now()->toDateTimeString();
    $name = fn (int $i): string => ArabicNormalizer::forSearch("اسم تجريبي {$i}");
    foreach (array_chunk(range(1, 3000), 1000) as $chunk) {
        DB::table('persons')->insert(array_map(fn (int $i): array => [
            'full_name' => "اسم تجريبي {$i}", 'search_name' => $name($i), 'source' => 'import',
            'national_id' => sprintf('71%07d', $i),
            'deleted_at' => $i % 100 === 0 ? $now : null, 'created_at' => $now, 'updated_at' => $now,
        ], $chunk));
    }
    $this->personIds = DB::table('persons')->orderBy('id')->pluck('id')->all();

    DB::table('saved_lists')->insert(array_map(fn (int $i): array => [
        'name' => "كشف {$i}", 'name_key' => "كشف {$i}",
        'created_at' => $now, 'updated_at' => $now,
    ], range(1, 500)));
    $this->listIds = DB::table('saved_lists')->orderBy('id')->pluck('id')->all();

    DB::table('saved_list_files')->insert(array_map(fn (int $listId): array => [
        'saved_list_id' => $listId, 'file_sha256' => hash('sha256', (string) $listId), 'sheet_index' => 0,
        'file_name' => 'list.xlsx', 'created_at' => $now, 'updated_at' => $now,
    ], $this->listIds));
    $files = DB::table('saved_list_files')->pluck('id', 'saved_list_id')->all();

    foreach (array_chunk(range(0, 9999), 1000) as $chunk) {
        DB::table('saved_list_rows')->insert(array_map(function (int $i) use ($files, $name, $now): array {
            $listId = $this->listIds[intdiv($i, 20)];
            $waits = $i % 10 === 0;

            return [
                'saved_list_id' => $listId, 'saved_list_file_id' => $files[$listId], 'row_number' => $i % 20 + 2,
                'search_name' => $name($i), 'person_id' => $waits ? null : $this->personIds[$i % 3000],
                'link_source' => $waits ? null : 'id', 'wait_reason' => $waits ? 'not_in_structure' : null,
                'diff_fields' => ! $waits && $i % 10 === 1 ? '["phone_primary"]' : null,
                'created_at' => $now, 'updated_at' => $now,
            ];
        }, $chunk));
    }
    DB::statement('ANALYZE TABLE persons, saved_lists, saved_list_files, saved_list_rows');

    $this->repository = app(SavedListRepository::class);
});

/** @return array{query: string, bindings: array<int, mixed>} the first statement sent that reads like the pattern */
function savedListStatement(array $sent, string $pattern): array
{
    $found = array_values(array_filter($sent, fn (array $one): bool => preg_match($pattern, $one['query']) === 1));
    expect($found)->not->toBeEmpty();

    return $found[0];
}

it('pages the lists by their key and counts the rows of the page through an index', function () {
    $sent = $this->sentQueries(fn () => $this->repository->paginate(20));

    $page = savedListStatement($sent, '/^select \* from `saved_lists`/');
    $this->assertAccessPath($page['query'], 'saved_lists', 'PRIMARY', ['index'], $page['bindings']);

    $counts = savedListStatement($sent, '/group by `saved_list_id`/');
    $plan = $this->explainRows($counts['query'], $counts['bindings'])[0];
    expect($plan->key)->toBeIn(['idx_saved_list_rows_list', 'idx_saved_list_rows_waiting'])
        ->and($plan->type)->toBeIn(['range', 'ref']);
});

it('reads the rows of a list through the index of the list', function () {
    $sent = $this->sentQueries(fn () => $this->repository->paginateRows($this->listIds[10], null, null, null, 50));
    $page = savedListStatement($sent, '/order by `id`/');
    $this->assertAccessPath($page['query'], 'saved_list_rows', 'idx_saved_list_rows_list', ['ref'], $page['bindings']);

    $sent = $this->sentQueries(fn () => iterator_to_array($this->repository->rowsInChunks($this->listIds[10])));
    $chunk = savedListStatement($sent, '/from `saved_list_rows`/');
    $this->assertAccessPath($chunk['query'], 'saved_list_rows', 'idx_saved_list_rows_list', ['ref', 'range'], $chunk['bindings']);
    expect((string) $this->explainRows($chunk['query'], $chunk['bindings'])[0]->Extra)->not->toContain('filesort');
});

it('finds the missing rows of a list through the index of the waiting ones', function () {
    $sent = $this->sentQueries(fn () => $this->repository->paginateRows($this->listIds[10], null, 'missing', null, 50));
    $count = savedListStatement($sent, '/count\(\*\)/');
    $this->assertAccessPath($count['query'], 'saved_list_rows', 'idx_saved_list_rows_waiting', ['ref', 'range'], $count['bindings']);

    $sent = $this->sentQueries(fn () => $this->repository->rowsWaiting($this->listIds[10], SavedListWaitReason::NotInStructure));
    $this->assertAccessPath($sent[0]['query'], 'saved_list_rows', 'idx_saved_list_rows_waiting', ['ref'], $sent[0]['bindings']);
});

it('reads and clears the differing rows of one list only', function (string $method) {
    $sent = $this->sentQueries(fn () => $this->repository->{$method}($this->listIds[10]));

    expect($sent)->toHaveCount(1);
    $plan = $this->explainRows($sent[0]['query'], $sent[0]['bindings'])[0];
    expect($plan->key)->toBeIn(['idx_saved_list_rows_list', 'idx_saved_list_rows_waiting'])
        ->and($plan->type)->toBeIn(['ref', 'range']);
})->with(['differingRows', 'clearDifferences']);

it('writes a group of rows by their primary key', function () {
    $ids = DB::table('saved_list_rows')->where('saved_list_id', $this->listIds[10])->limit(3)->pluck('id')->all();

    foreach ([
        $this->sentQueries(fn () => $this->repository->tieRows($ids, ['wait_reason' => 'add_failed'])),
        $this->sentQueries(fn () => $this->repository->setDifferences($ids, ['gender'])),
    ] as $sent) {
        $this->assertAccessPath($sent[0]['query'], 'saved_list_rows', 'PRIMARY', ['range'], $sent[0]['bindings']);
    }
});

it('reads the people a row is compared with by key, and the holders of its IDs by theirs', function () {
    $sent = $this->sentQueries(fn () => $this->repository->livePeople(array_slice($this->personIds, 0, 3)));
    $this->assertAccessPath($sent[0]['query'], 'persons', 'PRIMARY', ['range'], $sent[0]['bindings']);

    $sent = $this->sentQueries(fn () => $this->repository->nationalIdHolders(['710000001', '710000002'])); // @fake-pii
    $this->assertAccessPath($sent[0]['query'], 'persons', 'uq_persons_national_id', ['range'], $sent[0]['bindings']);
});

it('knows a saved sheet and a taken name by their unique keys', function () {
    $sent = $this->sentQueries(fn () => $this->repository->fileOf(hash('sha256', (string) $this->listIds[10]), 0));
    $this->assertAccessPath($sent[0]['query'], 'saved_list_files', 'uq_saved_list_files_sheet', ['const'], $sent[0]['bindings']);

    $sent = $this->sentQueries(fn () => $this->repository->nameTaken('كشف 11'));
    $this->assertAccessPath($sent[0]['query'], 'saved_lists', 'uq_saved_lists_name', ['const', 'ref'], $sent[0]['bindings']);
});

it('looks for deleted people of a name among the deleted only', function () {
    $sent = $this->sentQueries(fn () => $this->repository->deletedSearchNames([ArabicNormalizer::forSearch('اسم تجريبي 100')]));

    expect($sent)->toHaveCount(1);
    $this->assertAccessPath($sent[0]['query'], 'persons', 'idx_persons_is_deleted', ['ref'], $sent[0]['bindings']);
});

it('reads phones, cards and living ids by the primary key', function (string $method) {
    $sent = $this->sentQueries(fn () => $this->repository->{$method}(array_slice($this->personIds, 0, 3)));

    expect($sent)->toHaveCount(1);
    $this->assertAccessPath($sent[0]['query'], 'persons', 'PRIMARY', ['range'], $sent[0]['bindings']);
})->with(['phonesOf', 'personCards', 'activePersonIds']);
