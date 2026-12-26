<?php

use App\Enums\Currency;
use App\Repositories\Eloquent\EloquentCorrespondenceRepository;
use App\Repositories\Eloquent\EloquentCorrespondenceStudyRepository;
use App\Services\Search\SearchQueryClassifier;
use Illuminate\Support\Facades\DB;
use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

const CORRESPONDENCE_EXPLAIN_LETTERS = 3000;

// The queries of the correspondences (#247), built by the repositories the screens use. The tables are filled with a
// few thousand fake letters first: on an empty table the optimizer would never show a real access path.
beforeEach(function () {
    $this->probe = ExplainDataset::seeded()->probe;
    $this->letters = app(EloquentCorrespondenceRepository::class);
    $this->studies = app(EloquentCorrespondenceStudyRepository::class);
    seedCorrespondenceExplainRows();
});

// The facade is gone by the time afterAll runs, so the rows go after each test; purge() needs none.
afterEach(function () {
    DB::table('correspondence_case_studies')->delete();
    DB::table('correspondences')->delete();
});

afterAll(fn () => ExplainDataset::purge());

function seedCorrespondenceExplainRows(): void
{
    $governorates = DB::table('governorates')->pluck('id')->all();
    $studyIds = DB::table('case_studies')->orderBy('id')->limit(1000)->pluck('id')->all();
    $letters = [];

    foreach (range(1, CORRESPONDENCE_EXPLAIN_LETTERS) as $n) {
        $letters[] = [
            'kind' => 'group', 'outgoing_number' => $n, 'outgoing_year' => 2030, 'letter_date' => '2030-01-01',
            'governorate_id' => $governorates[$n % count($governorates)], 'currency' => $n % 2 === 0 ? 'USD' : 'ILS',
            'total_amount' => 100, 'studies_count' => 2, 'recipient_name' => 'x', 'signatory_name' => 'x',
            'created_at' => now(), 'updated_at' => now(),
        ];
    }
    foreach (array_chunk($letters, 500) as $chunk) {
        DB::table('correspondences')->insert($chunk);
    }

    $pivot = [];
    foreach (DB::table('correspondences')->orderBy('id')->pluck('id')->all() as $index => $id) {
        foreach ([0, 1] as $offset) {
            $pivot[] = [
                'correspondence_id' => $id, 'case_study_id' => $studyIds[($index + $offset) % count($studyIds)],
                'amount' => 50, 'currency' => $index % 2 === 0 ? 'USD' : 'ILS', 'full_name' => 'x', 'national_id' => 'x',
            ];
        }
    }
    foreach (array_chunk($pivot, 500) as $chunk) {
        DB::table('correspondence_case_studies')->insert($chunk);
    }

    DB::statement('ANALYZE TABLE correspondences');
    DB::statement('ANALYZE TABLE correspondence_case_studies');
}

it('reads the eligible studies of a governorate and a currency without a full scan', function (?string $search) {
    $person = app(SearchQueryClassifier::class)->classify($search);
    $query = $this->studies->pageQuery($this->probe['case_study_governorate_id'], Currency::Usd, $person);

    $this->assertNoFullScan($query);
})->with([
    'no search' => [null],
    'a name' => ['سامر النموذجي'],
]);

it('reads the eligible studies of a currency in every governorate without a full scan', function (?string $search) {
    $person = app(SearchQueryClassifier::class)->classify($search);

    $this->assertNoFullScan($this->studies->pageQuery(null, Currency::Usd, $person));
})->with([
    'no search' => [null],
    'a name' => ['سامر النموذجي'],
]);

it('reads the lines of a letter with the governorate of each study by primary key', function () {
    $letterId = (int) DB::table('correspondences')->orderBy('id')->value('id');

    $this->assertNoFullScan($this->letters->linesQuery($letterId));
});

it('lists the letters newest first from the primary key', function () {
    $this->assertNoFullScan($this->letters->listQuery()->limit(25));
});

it('finds the current letters of a page of studies through the study index', function () {
    $ids = DB::table('case_studies')->orderBy('id')->limit(100)->pluck('id')->all();

    $this->assertAccessPath($this->letters->currentLettersQuery($ids), 'pivot', 'idx_correspondence_case_studies_study', ['range', 'ref']);
});

it('reads the current letters of a page of studies with no full scan, also under the locking read', function () {
    $ids = DB::table('case_studies')->orderBy('id')->limit(100)->pluck('id')->all();

    $this->assertNoFullScan($this->letters->currentLettersQuery($ids));
    $this->assertNoFullScan($this->letters->currentLettersQuery($ids)->lockForUpdate());
});

it('reads the lines of one letter through the pair index', function () {
    $id = (int) DB::table('correspondences')->min('id');
    $query = DB::table('correspondence_case_studies')->where('correspondence_id', $id)->orderBy('id');

    $this->assertAccessPath($query, 'correspondence_case_studies', 'uq_correspondence_case_studies_pair', ['ref']);
});

it('finds the letters of one study through the study index and counts their studies through the pair index', function () {
    $studyId = (int) DB::table('correspondence_case_studies')->min('case_study_id');
    $query = $this->letters->lettersOfStudyQuery($studyId);

    $this->assertAccessPath($query, 'pivot', 'idx_correspondence_case_studies_study', ['ref', 'range']);
    $this->assertNoFullScan($query);
});

it('finds the letters of a batch of studies through the study index with no full scan', function () {
    $ids = DB::table('correspondence_case_studies')->orderBy('id')->limit(100)->pluck('case_study_id')->all();
    $query = $this->letters->lettersOfStudiesQuery($ids);

    $this->assertAccessPath($query, 'pivot', 'idx_correspondence_case_studies_study', ['ref', 'range']);
    $this->assertNoFullScan($query);
});

it('reads the letters of one study with its own line through the study index, newest first', function () {
    $studyId = (int) DB::table('correspondence_case_studies')->min('case_study_id');
    $query = $this->letters->lettersWithLineQuery($studyId);
    $expected = DB::table('correspondence_case_studies')->where('case_study_id', $studyId)->orderByDesc('correspondence_id')->pluck('correspondence_id');

    $this->assertUsesIndex($query, 'idx_correspondence_case_studies_study');
    $this->assertNoFullScan($query);
    $this->assertNoFullScan((clone $query)->lockForUpdate());
    expect($query->get())->toHaveCount($expected->count());
});

it('reaches one study line of one letter through the pair index', function () {
    $row = DB::table('correspondence_case_studies')->orderByDesc('id')->first();
    $query = DB::table('correspondence_case_studies')
        ->where('correspondence_id', $row->correspondence_id)->where('case_study_id', $row->case_study_id);

    $this->assertAccessPath($query, 'correspondence_case_studies', 'uq_correspondence_case_studies_pair', ['const', 'ref', 'range']);
});

it('reads the lines of a letter for its page by the pair index, the study and person by primary key, also locked', function () {
    $letterId = (int) DB::table('correspondences')->orderBy('id')->value('id');
    $query = $this->letters->editableLinesQuery($letterId);

    $this->assertNoFullScan($query);
    $this->assertNoFullScan((clone $query)->lock('for update of pivot'));
});

it('finds which letters of a page hold studies through the pair index', function () {
    $ids = DB::table('correspondences')->orderBy('id')->limit(50)->pluck('id')->all();

    $this->assertNoFullScan($this->letters->lettersWithStudiesQuery($ids));
});
