<?php

use App\Enums\DataReviewType;
use App\Enums\Gender;
use App\Enums\IdStatus;
use App\Enums\RoleSource;
use App\Models\DataReview;
use App\Models\ImportRun;
use App\Models\Person;
use App\Models\PersonRole;
use App\Models\SourceRecord;
use App\Support\ArabicNormalizer;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Support\ImportFixtures\ImportScenario;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['cache.default' => 'array']);
    $this->scenario = new ImportScenario;
});

afterEach(fn () => $this->scenario->cleanup());

/** @return array<string, mixed> the decoded JSON report */
function runImport(ImportScenario $scenario, array $extra = []): array
{
    expect(Artisan::call('persons:import', $scenario->options($extra)))->toBe(0);

    return json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
}

/** @return array<string, int> */
function tableCounts(): array
{
    return [
        'persons' => Person::withTrashed()->count(), 'roles' => PersonRole::count(), 'sources' => SourceRecord::count(),
        'reviews' => DataReview::count(), 'runs' => ImportRun::count(),
        'lookups' => DB::table('governorates')->count() + DB::table('sectors')->count() + DB::table('regions')->count()
            + DB::table('org_tasks')->count() + DB::table('committees')->count(),
    ];
}

function personById(string $id): Person
{
    return Person::query()->where('national_id', $id)->firstOrFail();
}

it('produces the exact expected numbers on the fake files', function () {
    $report = runImport($this->scenario);

    expect($report['counters'])->toBe([
        'rows_read' => 15, 'rows_skipped_unchanged' => 0, 'rows_rejected' => 1, 'persons_created' => 7, 'persons_merged' => 6,
        'duplicate_id_groups' => 1, 'invalid_ids' => 2, 'missing_ids' => 1, 'phones_discarded' => 1, 'lookups_created' => 8, 'reviews_created' => 9,
    ])
        ->and($report['created_by_source'])->toBe(['main' => 5, 'allowance' => 1, 'leadership' => 1])
        ->and($report['duplicate_not_merged'])->toBe(1)
        ->and($report['reviews_by_type'])->toBe([
            'duplicate_id_different_name' => 1, 'invalid_id' => 2, 'missing_id' => 1,
            'name_conflict' => 1, 'lookup_unresolved' => 2, 'phone_conflict' => 2,
        ])
        ->and($report['lookups_created_by_type'])->toBe(['governorate' => 1, 'sector' => 2, 'region' => 2, 'org_task' => 2, 'committee' => 1])
        ->and($report['leadership_sheet_committees'])->toBe(['لجنة 1' => ['لجنة 1']])
        ->and(tableCounts())->toMatchArray(['persons' => 7, 'sources' => 15, 'reviews' => 9, 'runs' => 1, 'lookups' => 8]);

    $run = ImportRun::query()->firstOrFail();
    expect($run->status->value)->toBe('completed')->and($run->persons_created)->toBe(7)->and($run->rows_read)->toBe(15);
});

it('fills gaps only and never overwrites an existing value', function () {
    runImport($this->scenario);
    $a = personById($this->scenario->idA);

    expect($a->full_name)->toBe($this->scenario->name(1))
        ->and($a->phone_primary)->toBe($this->scenario->phoneA)
        ->and($a->phone_secondary)->toBe($this->scenario->phoneA2)
        ->and($a->gender)->toBe(Gender::Female)
        ->and($a->in_allowance_list)->toBeTrue()
        ->and($a->is_leadership)->toBeTrue()
        ->and($a->is_verified)->toBeTrue();

    $conflict = DataReview::query()->where('type', DataReviewType::NameConflict->value)->firstOrFail();
    expect($conflict->person_id)->toBe($a->id)->and($conflict->field)->toBe('full_name')
        ->and($conflict->existing_value)->toBe($this->scenario->name(1))->and($conflict->incoming_value)->toBe($this->scenario->name(41))
        ->and($conflict->existing_source)->toBe(RoleSource::Main)->and($conflict->incoming_source)->toBe(RoleSource::Allowance);
});

it('keeps a name-conflicting row merged: its roles and flags are still added', function () {
    runImport($this->scenario);
    $a = personById($this->scenario->idA);

    expect(PersonRole::query()->where('person_id', $a->id)->pluck('source')->map(fn ($s) => $s->value)->sort()->values()->all())
        ->toBe(['allowance', 'leadership', 'leadership', 'main']);
});

it('imports invalid ids instead of rejecting them', function () {
    runImport($this->scenario);

    $checksum = personById($this->scenario->idBadChecksum);
    $format = Person::query()->where('national_id_raw', substr($this->scenario->idC, 0, 8))->firstOrFail();

    expect($checksum->id_status)->toBe(IdStatus::InvalidChecksum)
        ->and($format->national_id)->toBeNull()->and($format->id_status)->toBe(IdStatus::InvalidFormat)
        ->and($format->sector_id)->toBeNull()->and($format->region_id)->toBeNull()
        ->and(Person::query()->where('id_status', IdStatus::Missing->value)->count())->toBe(1)
        ->and(DataReview::query()->where('type', 'invalid_id')->count())->toBe(2)
        ->and(DataReview::query()->where('type', 'missing_id')->count())->toBe(1);
});

it('rejects a row without a name and never matches by name alone', function () {
    runImport($this->scenario);

    expect(SourceRecord::query()->where('outcome', 'rejected')->count())->toBe(1)
        ->and(Person::query()->where('national_id', $this->scenario->idC)->exists())->toBeFalse();
});

it('adds no roles or flags for a duplicate id with a different name', function () {
    runImport($this->scenario);
    $b = personById($this->scenario->idB);

    $skipped = SourceRecord::query()->where('outcome', 'duplicate_not_merged')->firstOrFail();
    $review = DataReview::query()->where('type', 'duplicate_id_different_name')->firstOrFail();

    expect($skipped->person_id)->toBe($b->id)->and($review->person_id)->toBe($b->id)
        ->and($b->full_name)->toBe($this->scenario->name(2))
        ->and(PersonRole::query()->where('person_id', $b->id)->where('source', 'main')->count())->toBe(1);
});

it('merges a duplicate id with the same name and counts it once per id', function () {
    $report = runImport($this->scenario);

    expect($report['counters']['duplicate_id_groups'])->toBe(1)
        ->and(SourceRecord::query()->where('source', 'main')->where('outcome', 'merged')->count())->toBe(1)
        ->and(Person::query()->where('national_id', $this->scenario->idA)->count())->toBe(1);
});

it('computes search_name for imported people exactly like the normalizer', function () {
    runImport($this->scenario);

    $people = Person::query()->get(['id', 'full_name', 'search_name']);
    expect($people)->not->toBeEmpty();
    $people->each(fn (Person $p) => expect($p->search_name)->toBe(ArabicNormalizer::forSearch($p->full_name)));
});

it('creates reference values from the main file only; later files leave them unresolved', function () {
    runImport($this->scenario);

    expect(personById($this->scenario->idD)->org_task_id)->toBeNull()
        ->and(DB::table('org_tasks')->pluck('name')->sort()->values()->all())->toBe(['مهمة 1', 'مهمة 2'])
        ->and(DB::table('committees')->count())->toBe(1);
});

it('is idempotent: a second run creates nothing and leaves every table as it was', function () {
    runImport($this->scenario);
    $before = tableCounts();

    $second = runImport($this->scenario);

    expect($second['counters']['persons_created'])->toBe(0)->and($second['counters']['reviews_created'])->toBe(0)
        ->and($second['counters']['lookups_created'])->toBe(0)
        ->and(tableCounts())->toBe([...$before, 'runs' => 2]);
    expect($second['counters']['persons_merged'])->toBe(0)
        ->and($second['counters']['rows_skipped_unchanged'])->toBeGreaterThan(0)
        ->and($second['counters']['rows_skipped_unchanged'])->toBe($second['counters']['rows_read']);
});

it('changes nothing in dry-run mode and reports the numbers of a real run', function () {
    Cache::put('lookup:governorates', ['x'], 60);
    $version = DataVersion::current();

    $dry = runImport($this->scenario, ['--dry-run' => true]);

    expect(tableCounts())->toBe(['persons' => 0, 'roles' => 0, 'sources' => 0, 'reviews' => 0, 'runs' => 0, 'lookups' => 0])
        ->and(Cache::get('lookup:governorates'))->toBe(['x'])
        ->and(DataVersion::current())->toBe($version)
        ->and($dry['dry_run'])->toBeTrue();

    $real = runImport($this->scenario);

    expect($real['counters'])->toBe($dry['counters'])
        ->and($real['reviews_by_type'])->toBe($dry['reviews_by_type'])
        ->and($real['lookups_created_by_type'])->toBe($dry['lookups_created_by_type'])
        ->and($real['id_statuses'])->toBe($dry['id_statuses']);
});

it('refuses to run in production', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(Artisan::call('persons:import', $this->scenario->options()))->toBe(1)
        ->and(tableCounts()['runs'])->toBe(0);
});

it('refuses a missing file before reading anything', function () {
    unlink($this->scenario->dir.DIRECTORY_SEPARATOR.'allowance.xlsx');

    expect(Artisan::call('persons:import', $this->scenario->options()))->toBe(1)
        ->and(tableCounts()['runs'])->toBe(0);
});

it('refuses a second concurrent run and releases the lock afterwards', function () {
    $lock = Cache::lock('persons-import', 60);
    $lock->get();

    expect(Artisan::call('persons:import', $this->scenario->options()))->toBe(1)
        ->and(tableCounts()['runs'])->toBe(0);

    $lock->release();
    expect(Artisan::call('persons:import', $this->scenario->options()))->toBe(0)
        ->and(Cache::lock('persons-import', 5)->get())->toBeTrue();
});

it('bumps data_version and drops the reference caches after a real run', function () {
    Cache::put('lookup:tree', ['x'], 60);
    $version = DataVersion::current();

    runImport($this->scenario);

    expect(DataVersion::current())->toBe($version + 1)->and(Cache::has('lookup:tree'))->toBeFalse();
});

it('prints and logs no name, id or phone from the files', function () {
    $logged = '';
    $capture = function (...$args) use (&$logged) {
        $logged .= json_encode($args, JSON_UNESCAPED_UNICODE);
    };
    Log::shouldReceive('info')->andReturnUsing($capture);
    Log::shouldReceive('error')->andReturnUsing($capture);
    Artisan::call('persons:import', $this->scenario->options(['--format' => 'text']));
    $text = Artisan::output();
    $json = json_encode(runImport($this->scenario, ['--dry-run' => true]), JSON_UNESCAPED_UNICODE);

    $s = $this->scenario;
    foreach ([$s->idA, $s->idB, $s->idBadChecksum, $s->phoneA, $s->phoneA2, $s->name(1), $s->name(2), $s->name(41)] as $secret) {
        expect($text)->not->toContain($secret)->and($json)->not->toContain($secret)->and($logged)->not->toContain($secret);
    }
    expect($logged)->not->toBe('');
});

it('stores a failed run with a message free of personal data', function () {
    $secret = $this->scenario->idA;
    $logged = '';
    $capture = function (...$args) use (&$logged) {
        $logged .= json_encode($args, JSON_UNESCAPED_UNICODE);
    };
    Log::shouldReceive('info')->andReturnUsing($capture);
    Log::shouldReceive('error')->andReturnUsing($capture);
    DB::listen(function ($query) use ($secret) {
        str_contains($query->sql, 'insert into `person_roles`') && throw new RuntimeException('boom '.$secret);
    });

    expect(Artisan::call('persons:import', $this->scenario->options()))->toBe(1);

    $run = ImportRun::query()->firstOrFail();
    expect($run->status->value)->toBe('failed')->and($run->error_message)->not->toBeEmpty()->and($run->error_message)->not->toContain($secret)
        ->and(Person::query()->count())->toBe(0)
        ->and($logged)->toContain('persons:import failed')->and($logged)->not->toContain($secret);
});

it('refreshes caches and data_version even when a run fails', function () {
    Cache::put('lookup:tree', ['x'], 60);
    $version = DataVersion::current();
    DB::listen(function ($query) {
        str_contains($query->sql, 'insert into `person_roles`') && throw new RuntimeException('boom');
    });

    expect(Artisan::call('persons:import', $this->scenario->options()))->toBe(1)
        ->and(DataVersion::current())->toBe($version + 1)->and(Cache::has('lookup:tree'))->toBeFalse();
});
