<?php

use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\ExternalPerson;
use App\Models\Governorate;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

it('creates the three tables and the user governorate column', function () {
    expect(Schema::hasTable('external_persons'))->toBeTrue()
        ->and(Schema::hasTable('external_cases'))->toBeTrue()
        ->and(Schema::hasTable('external_case_batches'))->toBeTrue()
        ->and(Schema::hasColumn('users', 'governorate_id'))->toBeTrue();
});

it('has the columns the design lists', function () {
    expect(Schema::getColumnListing('external_persons'))->toContain(
        'national_id', 'id_status', 'full_name', 'search_name', 'gender', 'birth_date', 'marital_status', 'phone',
        'governorate_id', 'address', 'created_by', 'updated_by', 'deleted_at',
    )->and(Schema::getColumnListing('external_cases'))->toContain(
        'external_person_id', 'governorate_id', 'outgoing_number', 'outgoing_year', 'letter_date', 'person_snapshot',
        'signatory_name', 'family_size', 'housing_type', 'housing_condition', 'rent_amount', 'rent_currency',
        'case_description', 'amount', 'currency', 'status', 'reviewed_at', 'reviewed_by', 'review_note', 'batch_id',
        'disbursed_at', 'disbursed_by', 'rejected_at', 'rejected_by', 'rejection_reason', 'deleted_at',
    )->and(Schema::getColumnListing('external_case_batches'))->toBe([
        'id', 'batch_number', 'batch_year', 'governorate_id', 'created_by', 'created_at', 'updated_at',
    ]);
});

it('creates every new model from its factory', function (string $model) {
    expect($model::factory()->create()->exists)->toBeTrue();
})->with([ExternalPerson::class, ExternalCase::class, ExternalCaseBatch::class]);

it('refuses a duplicate national id among external persons', function () {
    $first = ExternalPerson::factory()->create();

    expect(fn () => ExternalPerson::factory()->create(['national_id' => $first->national_id]))
        ->toThrow(QueryException::class);
});

it('refuses a duplicate outgoing number within a year but allows it in another year', function () {
    $case = ExternalCase::factory()->create(['outgoing_number' => 7, 'outgoing_year' => 2026]);

    expect(fn () => ExternalCase::factory()->create(['outgoing_number' => 7, 'outgoing_year' => 2026]))
        ->toThrow(QueryException::class)
        ->and(ExternalCase::factory()->create(['outgoing_number' => 7, 'outgoing_year' => 2027])->id)->not->toBe($case->id);
});

it('refuses a duplicate batch number within a year but allows it in another year', function () {
    ExternalCaseBatch::factory()->create(['batch_number' => 3, 'batch_year' => 2026]);

    expect(fn () => ExternalCaseBatch::factory()->create(['batch_number' => 3, 'batch_year' => 2026]))
        ->toThrow(QueryException::class)
        ->and(ExternalCaseBatch::factory()->create(['batch_number' => 3, 'batch_year' => 2027])->exists)->toBeTrue();
});

it('indexes every foreign key of the new tables', function (string $table) {
    $indexed = collect(Schema::getIndexes($table))->flatMap(fn (array $index): array => array_slice($index['columns'], 0, 1))->all();
    $foreign = collect(Schema::getForeignKeys($table))->flatMap(fn (array $key): array => $key['columns'])->all();

    expect(array_diff($foreign, $indexed))->toBe([]);
})->with(['external_persons', 'external_cases', 'external_case_batches']);

it('has no foreign key to persons from any of the new tables', function (string $table) {
    $targets = collect(Schema::getForeignKeys($table))->pluck('foreign_table')->all();

    expect($targets)->not->toContain('persons');
})->with(['external_persons', 'external_cases', 'external_case_batches']);

it('keeps the external person apart from the structure registry', function () {
    expect(method_exists(ExternalPerson::class, 'person'))->toBeFalse()
        ->and(method_exists(ExternalPerson::class, 'caseStudies'))->toBeFalse();
});

it('stores the status and the dates through the casts', function () {
    $case = ExternalCase::factory()->governorateApproved()->create()->fresh();

    expect($case->status->value)->toBe('governorate_approved')
        ->and($case->reviewed_at)->not->toBeNull()
        ->and($case->letter_date->toDateString())->toBe(now(config('app.business_timezone'))->toDateString());
});

it('soft deletes persons and cases', function () {
    $case = ExternalCase::factory()->create();
    $case->delete();
    $case->person->delete();

    expect(ExternalCase::count())->toBe(0)->and(ExternalCase::withTrashed()->count())->toBe(1)
        ->and(ExternalPerson::count())->toBe(0);
});

// MySQL refuses ON DELETE SET NULL on the base column of the stored generated column that enforces one account per
// governorate (#254), so the key is RESTRICT: a governorate that still has a user cannot be deleted.
it('refuses to delete a governorate that still has a user', function () {
    $governorate = Governorate::factory()->create();
    $user = User::factory()->create(['governorate_id' => $governorate->id]);

    expect(fn () => DB::table('governorates')->where('id', $governorate->id)->delete())->toThrow(QueryException::class)
        ->and($user->fresh()->governorate_id)->toBe($governorate->id);
});

it('refuses to delete a batch that still holds cases', function () {
    $batch = ExternalCaseBatch::factory()->create();
    $case = ExternalCase::factory()->create(['batch_id' => $batch->id]);

    expect(fn () => DB::table('external_case_batches')->where('id', $batch->id)->delete())->toThrow(QueryException::class)
        ->and($case->fresh()->batch_id)->toBe($batch->id);
});
