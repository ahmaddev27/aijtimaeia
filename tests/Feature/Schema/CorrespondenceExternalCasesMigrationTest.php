<?php

use App\Models\Correspondence;
use App\Models\ExternalCase;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

const EXTERNAL_PIVOT_COLUMNS = ['id', 'correspondence_id', 'external_case_id', 'amount', 'currency', 'full_name', 'national_id', 'phone', 'gender'];

function externalPivotMigration(): object
{
    return require database_path('migrations/2026_12_24_300001_create_correspondence_external_cases_table.php');
}

/** A letter row of the minimum the table asks for, so a pivot row has something to point at. */
function pivotLetter(): int
{
    return (int) DB::table('correspondences')->insertGetId([
        'kind' => 'individual', 'outgoing_number' => random_int(1, 9999), 'outgoing_year' => 2026, 'letter_date' => '2026-01-01',
        'currency' => 'USD', 'total_amount' => 100, 'studies_count' => 1, 'recipient_name' => 'x', 'signatory_name' => 'x',
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('creates the twin of the study pivot, without a task column', function () {
    expect(Schema::getColumnListing('correspondence_external_cases'))->toBe(EXTERNAL_PIVOT_COLUMNS);
});

it('names its unique pair and its case index like the study pivot', function () {
    $indexes = collect(Schema::getIndexes('correspondence_external_cases'))->keyBy('name');

    expect($indexes['uq_correspondence_external_cases_pair']['columns'])->toBe(['correspondence_id', 'external_case_id'])
        ->and($indexes['uq_correspondence_external_cases_pair']['unique'])->toBeTrue()
        ->and($indexes['idx_correspondence_external_cases_case']['columns'])->toBe(['external_case_id']);
});

it('refuses a second row for the same letter and case, and a case that does not exist', function () {
    $case = ExternalCase::factory()->create();
    $letter = pivotLetter();
    $row = ['correspondence_id' => $letter, 'external_case_id' => $case->id, 'amount' => 1, 'currency' => 'USD', 'full_name' => 'x', 'national_id' => 'x'];
    DB::table('correspondence_external_cases')->insert($row);

    expect(fn () => DB::table('correspondence_external_cases')->insert($row))->toThrow(QueryException::class)
        ->and(fn () => DB::table('correspondence_external_cases')->insert([...$row, 'external_case_id' => 999999]))->toThrow(QueryException::class);
});

it('restricts the deletion of a case that has a letter and cascades from the letter', function () {
    $case = ExternalCase::factory()->create();
    $letter = pivotLetter();
    DB::table('correspondence_external_cases')->insert(['correspondence_id' => $letter, 'external_case_id' => $case->id, 'amount' => 1, 'currency' => 'USD', 'full_name' => 'x', 'national_id' => 'x']);

    expect(fn () => DB::table('external_cases')->where('id', $case->id)->delete())->toThrow(QueryException::class);

    Correspondence::query()->whereKey($letter)->delete();
    expect(DB::table('correspondence_external_cases')->count())->toBe(0);
});

it('leaves the study pivot and the letters table as they were', function () {
    expect(Schema::getColumnListing('correspondence_case_studies'))->toContain('case_study_id', 'task')
        ->and(Schema::getColumnListing('correspondences'))->not->toContain('external_case_id');
});

it('drops on down() and comes back on up(), touching no other table', function () {
    $migration = externalPivotMigration();
    $before = collect(Schema::getTableListing())->reject(fn (string $table): bool => str_ends_with($table, 'correspondence_external_cases'))->sort()->values()->all();

    try {
        $migration->down();
        $without = collect(Schema::getTableListing())->sort()->values()->all();

        expect(Schema::hasTable('correspondence_external_cases'))->toBeFalse()->and($without)->toBe($before);
    } finally {
        Schema::hasTable('correspondence_external_cases') || $migration->up();
    }

    expect(Schema::hasTable('correspondence_external_cases'))->toBeTrue();
});
