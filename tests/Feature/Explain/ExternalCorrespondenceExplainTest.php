<?php

use App\Models\Governorate;
use App\Repositories\Eloquent\EloquentCorrespondenceRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExplainAssertions;

uses(RefreshDatabase::class, ExplainAssertions::class);

// The queries of the letters of humanitarian cases, on tables big enough for the optimizer to prefer the indexes.
beforeEach(function () {
    $governorate = Governorate::factory()->create()->id;
    $now = now()->toDateTimeString();

    DB::table('external_persons')->insert(array_map(fn (int $i): array => [
        'national_id' => (string) (800000000 + $i), 'id_status' => 'valid', 'full_name' => "اسم تجريبي {$i}", // @fake-pii
        'search_name' => "اسم تجريبي {$i}", 'governorate_id' => $governorate, 'created_at' => $now, 'updated_at' => $now,
    ], range(1, 200)));
    $personIds = DB::table('external_persons')->orderBy('id')->pluck('id')->all();

    foreach (array_chunk(range(1, 3000), 1000) as $chunk) {
        DB::table('external_cases')->insert(array_map(fn (int $i): array => [
            'external_person_id' => $personIds[$i % 200], 'governorate_id' => $governorate, 'outgoing_number' => $i, 'outgoing_year' => 2026,
            'letter_date' => '2026-01-01', 'person_snapshot' => '{}', 'family_size' => 5, 'housing_type' => 'owned', 'case_description' => 'x',
            'status' => 'disbursed', 'amount' => 10, 'currency' => 'USD', 'disbursed_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ], $chunk));
    }
    $caseIds = DB::table('external_cases')->orderBy('id')->pluck('id')->all();

    foreach (array_chunk($caseIds, 500) as $chunk) {
        DB::table('correspondences')->insert(array_map(fn (int $caseId): array => [
            'kind' => 'individual', 'outgoing_number' => $caseId, 'outgoing_year' => 2030, 'letter_date' => '2030-01-01', 'currency' => 'USD',
            'total_amount' => 10, 'studies_count' => 1, 'recipient_name' => 'x', 'signatory_name' => 'x', 'created_at' => $now, 'updated_at' => $now,
        ], $chunk));
    }
    $letterIds = DB::table('correspondences')->orderBy('id')->pluck('id')->all();

    foreach (array_chunk(array_keys($letterIds), 500) as $chunk) {
        DB::table('correspondence_external_cases')->insert(array_map(fn (int $index): array => [
            'correspondence_id' => $letterIds[$index], 'external_case_id' => $caseIds[$index], 'amount' => 10, 'currency' => 'USD',
            'full_name' => 'x', 'national_id' => 'x',
        ], $chunk));
    }

    DB::statement('ANALYZE TABLE external_cases, correspondences, correspondence_external_cases');
    $this->caseIds = array_slice($caseIds, 0, 100);
    $this->letterId = $letterIds[0];
    $this->letters = app(EloquentCorrespondenceRepository::class);
});

it('finds the current letters of a page of cases through the case index', function () {
    $this->assertAccessPath($this->letters->currentExternalLettersQuery($this->caseIds), 'pivot', 'idx_correspondence_external_cases_case', ['range', 'ref']);
});

it('reads the current letters of a page of cases with no full scan, also under the locking read', function () {
    $this->assertNoFullScan($this->letters->currentExternalLettersQuery($this->caseIds));
    $this->assertNoFullScan($this->letters->currentExternalLettersQuery($this->caseIds)->lockForUpdate());
});

it('reads the line of one letter through the pair index', function () {
    $query = DB::table('correspondence_external_cases')->where('correspondence_id', $this->letterId)->orderBy('id');

    $this->assertAccessPath($query, 'correspondence_external_cases', 'uq_correspondence_external_cases_pair', ['ref']);
});

it('finds the letters of one case through the case index and counts their cases through the pair index', function () {
    $query = $this->letters->lettersOfExternalCaseQuery($this->caseIds[0]);

    $this->assertAccessPath($query, 'pivot', 'idx_correspondence_external_cases_case', ['ref', 'range']);
    $this->assertNoFullScan($query);
});
