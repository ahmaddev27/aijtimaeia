<?php

use App\Enums\RoleSource;
use App\Models\Person;
use App\Services\Councils\CouncilsSheetReader;
use App\Services\Councils\CouncilsStateLoader;
use Database\Seeders\PerformanceSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\CommittedData;
use Tests\Support\CouncilsListKit as Kit;
use Tests\Support\ExplainAssertions;
use Tests\Support\FakeNationalId;

uses(ExplainAssertions::class);

// persons:merge-list reads the registry with a few bulk statements; each one on a registry table must use an index. The
// optimizer only picks one on a realistic table, so a seeded volume is committed and purged in afterAll.
const COUNCILS_EXPLAIN_PERSONS = 6000;

beforeEach(function () {
    CommittedData::track();
    config(['cache.default' => 'array']);
    $this->kit = new Kit;

    if (DB::table('persons')->count() === 0) {
        (new PerformanceSeeder)->withCount(COUNCILS_EXPLAIN_PERSONS)->run();
        DB::statement('ANALYZE TABLE persons, person_roles');
    }
});

afterEach(fn () => $this->kit->cleanup());

afterAll(fn () => CommittedData::purge());

it('reads the registry for a list through indexes only', function () {
    $known = Person::query()->whereNotNull('national_id')->whereNotNull('phone_primary')->orderBy('id')->limit(40)->get(['national_id', 'phone_primary', 'full_name']);
    $rows = [];

    foreach ($known as $index => $person) {
        $rows[] = Kit::row($index + 1, $person->full_name, (string) $person->national_id, $person->phone_primary);
    }

    foreach (range(1, 20) as $index) {
        $rows[] = Kit::row(100 + $index, 'سامي خالد منير الصفدي '.$index, FakeNationalId::withChecksum(), '05'.random_int(10000000, 99999999));
    }

    foreach ($known->take(10) as $index => $person) {
        $rows[] = [200 + $index, $person->full_name, null, null, null, ''];
    }

    $file = app(CouncilsSheetReader::class)->read($this->kit->file($rows));
    $statements = $this->sentQueries(fn () => app(CouncilsStateLoader::class)->load($file, RoleSource::Councils));
    $registry = array_filter($statements, fn (array $entry): bool => preg_match('/from `(persons|person_roles)`/', $entry['query']) === 1);

    expect($registry)->not->toBeEmpty();

    foreach ($registry as $entry) {
        $this->assertNoFullScan($entry['query'], $entry['bindings']);
    }

    $plans = json_encode(array_map(fn (array $entry): array => array_map(fn (object $row): ?string => $row->key, DB::select('EXPLAIN '.$entry['query'], $entry['bindings'])), array_values($registry)));
    expect($plans)->toContain('uq_persons_national_id')->toContain('ft_persons_names');
});
