<?php

use App\Models\Person;
use App\Models\Sector;
use App\Services\Import\LookupResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;
use Tests\Support\ImportFixtures\FakeWorkbookFactory;

uses(RefreshDatabase::class);

const TABLES_WRITTEN_BY_IMPORT = [
    'persons', 'person_roles', 'source_records', 'data_reviews', 'import_runs', 'governorates', 'sectors', 'regions',
    'org_tasks', 'committees', 'lookup_aliases',
];

beforeEach(function () {
    config(['cache.default' => 'array']);
    $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'import-lookup-'.bin2hex(random_bytes(5));
    mkdir($this->dir, 0700, true);
    $this->factory = new FakeWorkbookFactory;
    $this->ids = [];
});

afterEach(function () {
    $this->factory->cleanup();
    array_map(unlink(...), glob($this->dir.DIRECTORY_SEPARATOR.'*') ?: []);
    rmdir($this->dir);
});

/** A fresh fake id per label, kept so a test can find the person again. */
function lookupId(string $label): string
{
    static $ids = [];

    return $ids[$label] ??= FakeNationalId::withChecksum();
}

/**
 * Writes main.xlsx, allowance.xlsx and leadership.xlsx for one test.
 *
 * @param  list<array{0: string, 1: string, 2: string, 3: string}>  $main  label, governorate, sector, region
 * @param  list<array{0: string, 1: string, 2: string, 3: string}>  $allowance  label, governorate, sector, region
 */
function lookupFiles(string $dir, FakeWorkbookFactory $factory, array $main, array $allowance): void
{
    $mainRows = [['م', 'الاسم', 'الهوية', 'رقم جوال اساسي', 'رقم جوال تيار', 'المهمة', 'المسمى التنظيمي', 'المنطقة', 'القاطع', 'المحافظة', 'الحالة']];
    $allowanceRows = [['الاسم', 'الهوية', 'الجوال', 'المهمة التنظيمية', 'المنطقة', 'القاطع', 'المحافظة', '']];

    foreach ($main as $i => [$label, $gov, $sector, $region]) {
        $mainRows[] = [$i + 1, FakeWorkbookFactory::fakeName(crc32($label) % 1000), lookupId($label), FakePhone::local(), '', 'مهمة 1', 'عضو', $region, $sector, $gov, 'تم التحقق'];
    }

    foreach ($allowance as [$label, $gov, $sector, $region]) {
        $allowanceRows[] = [FakeWorkbookFactory::fakeName(crc32($label) % 1000), lookupId($label), FakePhone::local(), 'مهمة 1', $region, $sector, $gov, ''];
    }

    $leaders = [['الاسم', 'الهوية', '', 'المسمى التنظيمي', 'الجنس'], [FakeWorkbookFactory::fakeName(999), lookupId('leader'), FakePhone::local(), 'مسؤول', 'ذكر']];
    $files = [
        'main' => ['البيانات' => $mainRows], 'allowance' => ['كشف' => $allowanceRows],
        'leadership' => ['كلي' => $leaders, 'لجنة 1' => [['لجنة رقم 1'], ...$leaders]],
    ];

    foreach ($files as $name => $sheets) {
        copy($factory->write($name, $sheets), $dir.DIRECTORY_SEPARATOR.$name.'.xlsx');
    }
}

/** @return array<string, mixed> the decoded JSON report, or the exit code when the run is refused */
function runLookupImport(string $dir, array $extra = []): array
{
    $options = ['--path' => $dir, '--main' => 'main.xlsx', '--allowance' => 'allowance.xlsx', '--leadership' => 'leadership.xlsx', '--format' => 'json', ...$extra];
    $code = Artisan::call('persons:import', $options);
    $output = Artisan::output();

    return $code === 0 ? json_decode($output, true, flags: JSON_THROW_ON_ERROR) : ['exit' => $code, 'output' => $output];
}

function aliasCsv(string $dir, array $rows, string $header = 'type,governorate,alias,target'): string
{
    $path = $dir.DIRECTORY_SEPARATOR.'aliases.csv';
    file_put_contents($path, "\xEF\xBB\xBF".implode("\n", [$header, ...array_map(fn (array $r): string => implode(',', $r), $rows)])."\n");

    return $path;
}

/** @return array<string, int> */
function rowCounts(): array
{
    return array_combine(TABLES_WRITTEN_BY_IMPORT, array_map(fn (string $t): int => DB::table($t)->count(), TABLES_WRITTEN_BY_IMPORT));
}

function personSector(string $label): ?string
{
    $person = Person::query()->where('national_id', lookupId($label))->firstOrFail();

    return $person->sector_id === null ? null : Sector::query()->findOrFail($person->sector_id)->name;
}

function twoGovernorates(): array
{
    return [
        ['m1', 'ريمة', 'وسط ريمة', 'حي الزهور'],
        ['m2', 'نخلة', 'شمال نخلة', 'حي النور'],
    ];
}

function scopedAllowance(): array
{
    return [
        ['a1', 'ريمة', 'وسط', 'حي الزهور'],
        ['a2', 'نخلة', 'وسط', 'حي غريب'],
        ['a3', 'ريمة', 'شرق', ''],
    ];
}

it('resolves a sector inside its own governorate on a fresh database, in a dry run and a real run', function () {
    lookupFiles($this->dir, $this->factory, twoGovernorates(), scopedAllowance());
    $csv = aliasCsv($this->dir, [['sector', 'ريمة', 'شرق', 'وسط ريمة']]);
    $before = rowCounts();

    $dry = runLookupImport($this->dir, ['--dry-run' => true, '--aliases' => $csv]);

    expect(rowCounts())->toBe($before)
        ->and($dry['reviews_by_type']['lookup_unresolved'])->toBe(2)
        ->and($dry['notes']['aliases_applied_from_file'])->toBe(1);

    $real = runLookupImport($this->dir, ['--aliases' => $csv]);

    expect($real['reviews_by_type']['lookup_unresolved'])->toBe(2)
        ->and($real['notes']['aliases_applied_from_file'])->toBe(1)
        ->and(personSector('a1'))->toBe('وسط ريمة')
        ->and(personSector('a3'))->toBe('وسط ريمة')
        ->and(personSector('a2'))->toBeNull();
});

it('persists the file alias once its target exists and writes none in a dry run', function () {
    lookupFiles($this->dir, $this->factory, twoGovernorates(), scopedAllowance());
    $csv = aliasCsv($this->dir, [['sector', 'ريمة', 'شرق', 'وسط ريمة']]);

    runLookupImport($this->dir, ['--dry-run' => true, '--aliases' => $csv]);
    expect(DB::table('lookup_aliases')->count())->toBe(0);

    runLookupImport($this->dir, ['--aliases' => $csv]);
    $alias = DB::table('lookup_aliases')->first();

    expect(DB::table('lookup_aliases')->count())->toBe(1)
        ->and($alias->type)->toBe('sector')
        ->and((int) $alias->scope_id)->toBe((int) DB::table('governorates')->where('name', 'ريمة')->value('id'))
        ->and((int) $alias->target_id)->toBe((int) DB::table('sectors')->where('name', 'وسط ريمة')->value('id'));
});

it('does not resolve the same raw value inside another governorate', function () {
    lookupFiles($this->dir, $this->factory, twoGovernorates(), [['a2', 'نخلة', 'وسط', '']]);

    $report = runLookupImport($this->dir);

    expect($report['reviews_by_type']['lookup_unresolved'])->toBe(1)->and(personSector('a2'))->toBeNull();
});

it('leaves a value unresolved when two candidates match once the leading ال is ignored', function () {
    $main = [['m1', 'ريمة', 'الشمال الغربي', ''], ['m2', 'ريمة', 'شمال الغربي', ''], ['m3', 'نخلة', 'الجنوب الشرقي', '']];
    lookupFiles($this->dir, $this->factory, $main, [
        ['a1', 'ريمة', 'الشمال  غربي', ''], ['a2', 'نخلة', 'جنوب شرقي', ''], ['a3', 'ريمة', 'جنوب شرقي', ''],
    ]);

    $report = runLookupImport($this->dir);

    expect($report['reviews_by_type']['lookup_unresolved'])->toBe(2)
        ->and(personSector('a1'))->toBeNull()
        ->and(personSector('a2'))->toBe('الجنوب الشرقي')
        ->and(personSector('a3'))->toBeNull();
});

it('looks a region up inside the sector the person already has when the row sector does not resolve', function () {
    $main = [
        ['p1', 'ريمة', 'وسط ريمة', ''],
        ['m2', 'ريمة', 'وسط ريمة', 'حي الزهور'],
        ['m3', 'ريمة', 'غرب ريمة', 'حي الزهور'],
    ];
    lookupFiles($this->dir, $this->factory, $main, [['p1', 'ريمة', 'قاطع غريب', 'حي الزهور']]);

    $report = runLookupImport($this->dir);
    $person = Person::query()->where('national_id', lookupId('p1'))->firstOrFail();

    expect($person->region_id)->toBe((int) DB::table('regions')->where('name', 'حي الزهور')->where('sector_id', $person->sector_id)->value('id'))
        ->and($report['reviews_by_type']['lookup_unresolved'])->toBe(1)
        ->and($report['notes']['lookup_unresolved_on_known_field'])->toBe(1);
});

it('keeps an alias an admin added ahead of an entry of the file', function () {
    $now = now();
    $gov = DB::table('governorates')->insertGetId(['name' => 'ريمة', 'name_normalized' => LookupResolver::normalize('ريمة'), 'created_at' => $now, 'updated_at' => $now]);
    $port = DB::table('sectors')->insertGetId(['governorate_id' => $gov, 'name' => 'ميناء ريمة', 'name_normalized' => LookupResolver::normalize('ميناء ريمة'), 'created_at' => $now, 'updated_at' => $now]);
    DB::table('lookup_aliases')->insert(['type' => 'sector', 'scope_id' => $gov, 'alias' => 'شرق', 'alias_normalized' => LookupResolver::normalize('شرق'), 'target_id' => $port, 'created_at' => $now, 'updated_at' => $now]);
    lookupFiles($this->dir, $this->factory, [['m1', 'ريمة', 'وسط ريمة', '']], [['a3', 'ريمة', 'شرق', '']]);

    runLookupImport($this->dir, ['--aliases' => aliasCsv($this->dir, [['sector', 'ريمة', 'شرق', 'وسط ريمة']])]);

    expect(personSector('a3'))->toBe('ميناء ريمة')
        ->and(DB::table('lookup_aliases')->count())->toBe(1)
        ->and((int) DB::table('lookup_aliases')->value('target_id'))->toBe($port);
});

it('rejects an invalid alias file with a fixed message that echoes no value', function (array $rows, string $header) {
    lookupFiles($this->dir, $this->factory, twoGovernorates(), scopedAllowance());
    $csv = aliasCsv($this->dir, $rows, $header);

    $result = runLookupImport($this->dir, ['--aliases' => $csv]);

    expect($result['exit'])->toBe(1)
        ->and($result['output'])->toContain('ملف الأسماء البديلة غير صالح')
        ->and($result['output'])->not->toContain('قيمةسرية')
        ->and(DB::table('import_runs')->count())->toBe(0);
})->with([
    'unknown type' => [[['planet', '', 'قيمةسرية', 'وسط ريمة']], 'type,governorate,alias,target'],
    'empty alias' => [[['sector', 'ريمة', '', 'قيمةسرية']], 'type,governorate,alias,target'],
    'empty target' => [[['sector', 'ريمة', 'قيمةسرية', '']], 'type,governorate,alias,target'],
    'governorate on a region alias' => [[['region', 'ريمة', 'قيمةسرية', 'حي الزهور']], 'type,governorate,alias,target'],
    'wrong header' => [[['sector', 'ريمة', 'قيمةسرية', 'وسط ريمة']], 'kind,place,alias,target'],
]);

it('rejects a missing alias file', function () {
    lookupFiles($this->dir, $this->factory, twoGovernorates(), scopedAllowance());

    $result = runLookupImport($this->dir, ['--aliases' => $this->dir.DIRECTORY_SEPARATOR.'absent.csv']);

    expect($result['exit'])->toBe(1)->and($result['output'])->toContain('ملف الأسماء البديلة غير صالح')
        ->and(DB::table('import_runs')->count())->toBe(0);
});

function personRegion(string $label): ?string
{
    $person = Person::query()->where('national_id', lookupId($label))->firstOrFail();

    return $person->region_id === null ? null : DB::table('regions')->where('id', $person->region_id)->value('name');
}

it('derives the sector from the region when the row leaves the sector empty', function () {
    $main = [...twoGovernorates(), ['m3', 'ريمة', '', '']];
    $allowance = [
        ['n1', 'ريمة', '', 'حي الزهور'],
        ['m3', 'نخلة', 'شمال نخلة', 'حي النور'],
    ];
    lookupFiles($this->dir, $this->factory, $main, $allowance);

    runLookupImport($this->dir);

    expect(personRegion('n1'))->toBe('حي الزهور')->and(personSector('n1'))->toBe('وسط ريمة');
});

it('never leaves a region without its sector, and keeps a region of another governorate off the person', function () {
    $main = [...twoGovernorates(), ['m3', 'ريمة', '', '']];
    $allowance = [['m3', 'نخلة', 'شمال نخلة', 'حي النور']];
    lookupFiles($this->dir, $this->factory, $main, $allowance);

    runLookupImport($this->dir);

    expect(Person::query()->whereNotNull('region_id')->whereNull('sector_id')->count())->toBe(0)
        ->and(personRegion('m3'))->toBeNull()->and(personSector('m3'))->toBeNull();
});
