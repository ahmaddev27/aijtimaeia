<?php

use App\Jobs\RecomputeSearchNamesJob;
use App\Models\Person;
use App\Models\SourceRecord;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\CommittedData;
use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;
use Tests\Support\FakeViteManifest;
use Tests\Support\ImportFixtures\FakeWorkbookFactory;
use Tests\Support\NameSearchProbe;

// A multi-row upsert of a FULLTEXT column left only the last row of the statement in the index (#385). InnoDB FULLTEXT
// only sees committed rows, so these tests commit, and they search through the app, which reads rows.
uses(DatabaseTruncation::class);

const BULK_PEOPLE = 6;

beforeEach(function () {
    CommittedData::track();
    FakeViteManifest::install();
    config(['cache.default' => 'array']);
});
afterEach(fn () => FakeViteManifest::remove());
afterAll(fn () => CommittedData::purge());

it('keeps every person findable after persons:fill-other-names changes many in one chunk', function () {
    $people = NameSearchProbe::peopleWithOtherSpelling(BULK_PEOPLE);
    Person::query()->update(['other_names' => null, 'other_search_names' => null]);

    $this->artisan('persons:fill-other-names')->expectsOutputToContain('أفراد تغيّرت أسماؤهم الأخرى: '.BULK_PEOPLE)->assertSuccessful();

    NameSearchProbe::assertEveryoneFound($this, $people);
});

it('keeps every person findable after the search-name rebuild changes many in one chunk', function () {
    $people = NameSearchProbe::peopleWithOtherSpelling(BULK_PEOPLE);
    $this->artisan('persons:fill-other-names')->assertSuccessful();

    foreach ($people as $person) {
        DB::table('persons')->where('id', $person->id)->update(['search_name' => 'قديم '.$person->id]);
    }

    (new RecomputeSearchNamesJob)->handle();

    NameSearchProbe::assertEveryoneFound($this, $people);
});

/**
 * @param  list<string>  $ids
 * @return array<string, string> the options of persons:import for a folder holding the three files
 */
function bulkImportFiles(array $ids): array
{
    $factory = new FakeWorkbookFactory;
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'bulk-name-'.bin2hex(random_bytes(5));
    mkdir($dir, 0700, true);
    $head = ['م', 'الاسم', 'الهوية', 'رقم جوال اساسي', 'رقم جوال تيار', 'المهمة', 'المسمى التنظيمي', 'المنطقة', 'القاطع', 'المحافظة', 'الحالة'];
    $main = [$head];
    $allowance = [['الاسم', 'الهوية', 'الجوال', 'المهمة التنظيمية', '']];

    foreach ($ids as $index => $id) {
        $main[] = [$index + 1, NameSearchProbe::approvedName($index), $id, FakePhone::local(), '', 'مهمة 1', 'عضو', 'منطقة 1', 'قاطع 1', 'السهل', 'تم التحقق'];
        $allowance[] = [NameSearchProbe::otherSpelling($index), $id, '', 'مهمة 1', ''];
    }

    $leadership = [['الاسم', 'الهوية', '', 'المسمى التنظيمي', 'الجنس'], [FakeWorkbookFactory::fakeName(90), FakeNationalId::withChecksum(), FakePhone::local(), 'مسؤول', 'ذكر']];
    copy($factory->write('main', ['البيانات' => $main]), $dir.DIRECTORY_SEPARATOR.'main.xlsx');
    copy($factory->write('allowance', ['كشف' => $allowance]), $dir.DIRECTORY_SEPARATOR.'allowance.xlsx');
    copy($factory->write('leadership', ['كلي' => $leadership, 'لجنة 1' => [['لجنة رقم 1'], ...$leadership]]), $dir.DIRECTORY_SEPARATOR.'leadership.xlsx');
    $factory->cleanup();

    return ['--path' => $dir, '--main' => 'main.xlsx', '--allowance' => 'allowance.xlsx', '--leadership' => 'leadership.xlsx', '--format' => 'json'];
}

function bulkImportCleanup(array $options): void
{
    array_map(unlink(...), glob($options['--path'].DIRECTORY_SEPARATOR.'*') ?: []);
    rmdir($options['--path']);
}

it('keeps every person findable after an import creates many people with another spelling', function () {
    $ids = array_map(fn () => FakeNationalId::withChecksum(), range(1, BULK_PEOPLE));
    $options = bulkImportFiles($ids);

    expect(Artisan::call('persons:import', $options))->toBe(0);
    bulkImportCleanup($options);

    $people = array_map(fn (string $id) => Person::query()->where('national_id', $id)->firstOrFail(), $ids);
    NameSearchProbe::assertEveryoneFound($this, $people);
});

it('keeps every person findable after an import updates many existing people and brings another spelling', function () {
    $ids = array_map(fn () => FakeNationalId::withChecksum(), range(1, BULK_PEOPLE));
    $people = [];

    foreach ($ids as $index => $id) {
        $people[] = Person::factory()->create(['national_id' => $id, 'full_name' => NameSearchProbe::approvedName($index), 'phone_primary' => null, 'is_verified' => false]);
    }

    $options = bulkImportFiles($ids);
    expect(Artisan::call('persons:import', $options))->toBe(0);
    bulkImportCleanup($options);

    expect(Person::query()->whereIn('id', array_column($people, 'id'))->where('is_verified', true)->count())->toBe(BULK_PEOPLE)
        ->and(SourceRecord::query()->whereIn('person_id', array_column($people, 'id'))->count())->toBeGreaterThanOrEqual(BULK_PEOPLE * 2);
    NameSearchProbe::assertEveryoneFound($this, $people);
});
