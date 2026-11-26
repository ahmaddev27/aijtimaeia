<?php

use App\Enums\IdStatus;
use App\Support\ArabicNormalizer;
use App\Support\NationalId;
use Database\Seeders\PerformanceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

const SEEDED_PERSONS = 2500;

function seedPersons(int $count = SEEDED_PERSONS): void
{
    (new PerformanceSeeder)->withCount($count)->run();
}

it('creates the requested number of persons across batches', function () {
    seedPersons();

    expect(DB::table('persons')->count())->toBe(SEEDED_PERSONS);
});

it('is reproducible for a fixed seed', function () {
    seedPersons(300);
    $first = DB::table('persons')->orderBy('id')->pluck('national_id', 'full_name')->all();

    DB::table('case_studies')->delete();
    DB::table('person_roles')->delete();
    DB::table('persons')->delete();
    seedPersons(300);

    expect(DB::table('persons')->orderBy('id')->pluck('national_id', 'full_name')->all())->toBe($first);
});

it('gives every non-empty national id a unique fake value with a correct status', function () {
    seedPersons();

    $ids = DB::table('persons')->whereNotNull('national_id')->pluck('national_id');
    expect($ids->unique())->toHaveCount($ids->count());

    $valid = DB::table('persons')->where('id_status', IdStatus::Valid->value)->pluck('national_id');
    expect($valid->every(fn (string $id) => NationalId::hasValidChecksum($id)))->toBeTrue();

    $badChecksum = DB::table('persons')->where('id_status', IdStatus::InvalidChecksum->value)->get(['national_id', 'national_id_raw']);
    expect($badChecksum)->not->toBeEmpty()
        ->and($badChecksum->every(fn ($p) => ! NationalId::hasValidChecksum($p->national_id) && $p->national_id_raw === $p->national_id))->toBeTrue();
});

it('stores raw values for invalid formats and nothing for missing ids', function () {
    seedPersons();

    $badFormat = DB::table('persons')->where('id_status', IdStatus::InvalidFormat->value)->get(['national_id', 'national_id_raw']);
    expect($badFormat)->not->toBeEmpty()
        ->and($badFormat->every(fn ($p) => $p->national_id === null && $p->national_id_raw !== null))->toBeTrue();

    $missing = DB::table('persons')->where('id_status', IdStatus::Missing->value)->get(['national_id', 'national_id_raw']);
    expect($missing)->not->toBeEmpty()
        ->and($missing->every(fn ($p) => $p->national_id === null && $p->national_id_raw === null))->toBeTrue();
});

it('keeps non-valid ids around 0.2 percent', function () {
    seedPersons();

    $share = DB::table('persons')->where('id_status', '!=', IdStatus::Valid->value)->count() / SEEDED_PERSONS;

    expect($share)->toBeGreaterThan(0.001)->toBeLessThan(0.004);
});

it('computes search_name with the normalizer', function () {
    seedPersons(200);

    $rows = DB::table('persons')->get(['full_name', 'search_name']);

    expect($rows->every(fn ($p) => $p->search_name === ArabicNormalizer::forSearch($p->full_name)))->toBeTrue();
});

it('places people consistently in governorate, sector and region', function () {
    seedPersons();

    $inconsistent = DB::table('persons')
        ->join('sectors', 'sectors.id', '=', 'persons.sector_id')
        ->join('regions', 'regions.id', '=', 'persons.region_id')
        ->whereColumn('sectors.governorate_id', '!=', 'persons.governorate_id')
        ->orWhereColumn('regions.sector_id', '!=', 'persons.sector_id')
        ->count();

    expect($inconsistent)->toBe(0)
        ->and(DB::table('governorates')->count())->toBe(5);
});

it('creates one role per leadership and allowance flag', function () {
    seedPersons();

    expect(DB::table('person_roles')->where('source', 'leadership')->count())
        ->toBe(DB::table('persons')->where('is_leadership', true)->count())
        ->and(DB::table('person_roles')->where('source', 'allowance')->count())
        ->toBe(DB::table('persons')->where('in_allowance_list', true)->count());
});

it('refuses to run in production with an Arabic message', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(fn () => seedPersons(10))->toThrow(RuntimeException::class, 'الإنتاج');
    expect(DB::table('persons')->count())->toBe(0);
});

it('refuses to run when persons already exist', function () {
    seedPersons(10);

    expect(fn () => seedPersons(10))->toThrow(RuntimeException::class, 'ليس فارغاً');
});

it('is not part of the default seeder', function () {
    expect(file_get_contents(database_path('seeders/DatabaseSeeder.php')))->not->toContain('PerformanceSeeder');
});

it('adds case studies over every status, with both currencies on the disbursed ones only and continues the number sequence', function () {
    (new PerformanceSeeder)->withCount(500)->withCaseStudyCount(1000)->run();

    expect(DB::table('case_studies')->count())->toBe(1000)
        ->and(DB::table('case_studies')->distinct()->pluck('status')->count())->toBe(3)
        ->and(DB::table('case_studies')->where('status', 'disbursed')->distinct()->pluck('currency')->sort()->values()->all())->toBe(['ILS', 'USD'])
        ->and(DB::table('case_studies')->where('status', 'disbursed')->whereNull('amount')->count())->toBe(0)
        ->and(DB::table('case_studies')->where('status', '!=', 'disbursed')->where(fn ($q) => $q->whereNotNull('amount')->orWhereNotNull('currency'))->count())->toBe(0);

    $perYear = DB::table('case_studies')->selectRaw('outgoing_year, MAX(outgoing_number) m')->groupBy('outgoing_year')->pluck('m', 'outgoing_year');
    foreach ($perYear as $year => $max) {
        expect((int) DB::table('document_sequences')->where('year', $year)->value('last_number'))->toBe((int) $max);
    }
});
