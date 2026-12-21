<?php

use App\Enums\IdStatus;
use App\Enums\PersonSource;
use App\Enums\RoleSource;
use App\Models\DataReview;
use App\Models\ImportRun;
use App\Models\LookupAlias;
use App\Models\Person;
use App\Models\PersonRole;
use App\Models\SourceRecord;
use App\Support\ArabicNormalizer;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CouncilsListKit as Kit;
use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['cache.default' => 'array']);
    $this->kit = new Kit;
});

afterEach(fn () => $this->kit->cleanup());

/** @return array<string, int> */
function councilsCounts(): array
{
    return [
        'persons' => Person::withTrashed()->count(), 'roles' => PersonRole::count(), 'records' => SourceRecord::count(),
        'reviews' => DataReview::count(), 'runs' => ImportRun::count(), 'audit' => Activity::query()->count(),
    ];
}

function councilsPerson(string $name, array $attributes = []): Person
{
    return Person::factory()->create(['full_name' => $name] + $attributes);
}

it('writes nothing in a dry run and prints neither a name nor an id nor a phone', function () {
    Kit::governorate('محافظة السهل');
    $oldId = FakeNationalId::withChecksum();
    $newId = FakeNationalId::withChecksum();
    $phone = FakePhone::local();
    $path = $this->kit->file([
        Kit::row(1, 'سامي خالد منير الحداد', $oldId, $phone, 'خيمة قرب الميناء'),
        Kit::row(2, 'ليلى حسن أحمد النجار', $newId, FakePhone::local(), 'مدرسة الإيواء', 'محافظة السهل'),
    ]);
    councilsPerson('سامي خالد منير الصفدي', ['national_id' => $oldId]);
    $before = councilsCounts();
    $version = DataVersion::current();

    [$code, $output, $report] = $this->kit->run($path, ['--dry-run' => true]);

    expect($code)->toBe(0)
        ->and(councilsCounts())->toBe($before)
        ->and(DataVersion::current())->toBe($version)
        ->and($report['dry_run'])->toBeTrue()
        ->and($report['counters'])->toMatchArray([
            'rows' => 2, 'valid_ids' => 2, 'existing' => 1, 'new' => 1, 'people_created' => 1, 'names_added' => 1,
            'phones_changed' => 1, 'addresses_filled' => 1, 'roles_added' => 2, 'reviews_opened' => 0,
        ]);

    $secrets = [$oldId, $newId, ltrim($phone, '0'), 'الحداد', 'النجار', 'الميناء', 'الإيواء'];
    Artisan::call('persons:merge-list', ['file' => $path, '--dry-run' => true]);
    $text = Artisan::output();

    foreach ($secrets as $secret) {
        expect($output)->not->toContain($secret)->and($text)->not->toContain($secret);
    }
});

it('keeps the registry name and adds the file spelling as an alternate name once', function () {
    $id = FakeNationalId::withChecksum();
    $sameId = FakeNationalId::withChecksum();
    $person = councilsPerson('سامي خالد منير الصفدي', ['national_id' => $id]);
    $same = councilsPerson('ليلى حسن أحمد النجار', ['national_id' => $sameId]);
    $path = $this->kit->file([
        Kit::row(1, 'سامي خالد منير الحداد', $id, null),
        Kit::row(2, 'ليلى حسن احمد النجار', $sameId, null),
    ]);

    [, , $report] = $this->kit->run($path);
    $this->kit->run($path);

    expect($report['counters']['names_added'])->toBe(1)
        ->and($person->refresh()->full_name)->toBe('سامي خالد منير الصفدي')
        ->and($person->other_names)->toBe(['سامي خالد منير الحداد'])
        ->and($person->other_search_names)->toBe(ArabicNormalizer::forSearch('سامي خالد منير الحداد'))
        ->and($same->refresh()->other_names)->toBeNull();
});

it('moves the file phone to primary and the old primary to secondary, swapping when it was the secondary', function () {
    [$old, $oldSecond, $fresh] = [FakePhone::local(), FakePhone::local(), FakePhone::local()];
    $changed = councilsPerson('أحمد سالم خليل البرغوثي', ['national_id' => $a = FakeNationalId::withChecksum(), 'phone_primary' => $old, 'phone_secondary' => $oldSecond]);
    $swapped = councilsPerson('محمود ياسر عودة شاهين', ['national_id' => $b = FakeNationalId::withChecksum(), 'phone_primary' => $old, 'phone_secondary' => $oldSecond]);
    $equal = councilsPerson('خالد منير سامي قاسم', ['national_id' => $c = FakeNationalId::withChecksum(), 'phone_primary' => $old, 'phone_secondary' => $oldSecond]);
    $none = councilsPerson('هدى سعاد رنا حمدان', ['national_id' => $d = FakeNationalId::withChecksum(), 'phone_primary' => null, 'phone_secondary' => null]);
    $path = $this->kit->file([
        Kit::row(1, $changed->full_name, $a, $fresh),
        Kit::row(2, $swapped->full_name, $b, $oldSecond),
        Kit::row(3, $equal->full_name, $c, $old),
        Kit::row(4, $none->full_name, $d, $fresh),
    ]);

    [, , $report] = $this->kit->run($path);

    expect($changed->refresh()->only(['phone_primary', 'phone_secondary']))->toBe(['phone_primary' => $fresh, 'phone_secondary' => $old])
        ->and($swapped->refresh()->only(['phone_primary', 'phone_secondary']))->toBe(['phone_primary' => $oldSecond, 'phone_secondary' => $old])
        ->and($equal->refresh()->only(['phone_primary', 'phone_secondary']))->toBe(['phone_primary' => $old, 'phone_secondary' => $oldSecond])
        ->and($none->refresh()->only(['phone_primary', 'phone_secondary']))->toBe(['phone_primary' => $fresh, 'phone_secondary' => null])
        ->and($report['counters'])->toMatchArray(['phones_changed' => 3, 'phones_lost_secondary' => 1]);

    $entry = Activity::query()->where('subject_id', $changed->id)->where('event', 'updated')->firstOrFail();
    expect($entry->attribute_changes['old'])->toMatchArray(['phone_primary' => $old, 'phone_secondary' => $oldSecond])
        ->and($entry->attribute_changes['attributes'])->toMatchArray(['phone_primary' => $fresh, 'phone_secondary' => $old]);
});

it('fills an empty address and never overwrites one', function () {
    $empty = councilsPerson('أحمد سالم خليل البرغوثي', ['national_id' => $a = FakeNationalId::withChecksum(), 'address' => null]);
    $blank = councilsPerson('محمود ياسر عودة شاهين', ['national_id' => $b = FakeNationalId::withChecksum(), 'address' => '  ']);
    $kept = councilsPerson('خالد منير سامي قاسم', ['national_id' => $c = FakeNationalId::withChecksum(), 'address' => 'عنوان قديم']);
    $path = $this->kit->file([
        Kit::row(1, $empty->full_name, $a, null, 'خيمة 5'),
        Kit::row(2, $blank->full_name, $b, null, 'خيمة 6'),
        Kit::row(3, $kept->full_name, $c, null, 'خيمة 7'),
    ]);

    [, , $report] = $this->kit->run($path);

    expect($empty->refresh()->address)->toBe('خيمة 5')
        ->and($blank->refresh()->address)->toBe('خيمة 6')
        ->and($kept->refresh()->address)->toBe('عنوان قديم')
        ->and($report['counters']['addresses_filled'])->toBe(2);
});

it('adds the councils role once and keeps an existing one', function () {
    $has = councilsPerson('أحمد سالم خليل البرغوثي', ['national_id' => $a = FakeNationalId::withChecksum()]);
    $lacks = councilsPerson('محمود ياسر عودة شاهين', ['national_id' => $b = FakeNationalId::withChecksum()]);
    PersonRole::factory()->create(['person_id' => $has->id, 'source' => RoleSource::Councils, 'title' => 'عضو مجلس تنظيمي', 'title_normalized' => ArabicNormalizer::forSearch('عضو مجلس تنظيمي')]);
    $path = $this->kit->file([Kit::row(1, $has->full_name, $a, null), Kit::row(2, $lacks->full_name, $b, null)]);

    [, , $report] = $this->kit->run($path);
    $this->kit->run($path);

    $role = PersonRole::query()->where('person_id', $lacks->id)->firstOrFail();

    expect($report['counters']['roles_added'])->toBe(1)
        ->and(PersonRole::query()->whereIn('person_id', [$has->id, $lacks->id])->count())->toBe(2)
        ->and($role->source)->toBe(RoleSource::Councils)->and($role->title)->toBe('عضو مجلس تنظيمي')
        ->and($role->committee_id)->toBeNull();
});

it('creates a new person with the governorate resolved through the governorate aliases', function () {
    $governorate = Kit::governorate('محافظة السهل');
    LookupAlias::query()->create(['type' => 'governorate', 'scope_id' => 0, 'alias' => 'السهل الشمالي', 'target_id' => $governorate->id]);
    $byName = FakeNationalId::withChecksum();
    $byAlias = FakeNationalId::withChecksum();
    $phone = FakePhone::local();
    $path = $this->kit->file([
        Kit::row(1, 'ليلى حسن أحمد النجار', $byName, $phone, 'مدرسة الإيواء', 'محافظة السهل'),
        Kit::row(2, 'ياسر خالد منير قاسم', $byAlias, null, null, 'السهل الشمالي'),
    ]);

    [, , $report] = $this->kit->run($path);

    $person = Person::query()->where('national_id', $byName)->firstOrFail();
    expect($report['counters'])->toMatchArray(['new' => 2, 'people_created' => 2, 'governorate_by_column' => 2, 'governorate_unresolved' => 0])
        ->and($person->full_name)->toBe('ليلى حسن أحمد النجار')
        ->and($person->search_name)->toBe(ArabicNormalizer::forSearch('ليلى حسن أحمد النجار'))
        ->and($person->phone_primary)->toBe($phone)->and($person->address)->toBe('مدرسة الإيواء')
        ->and($person->governorate_id)->toBe($governorate->id)
        ->and($person->id_status)->toBe(IdStatus::Valid)->and($person->source)->toBe(PersonSource::Import)
        ->and(Person::query()->where('national_id', $byAlias)->value('governorate_id'))->toBe($governorate->id)
        ->and(PersonRole::query()->where('person_id', $person->id)->value('source'))->toBe(RoleSource::Councils);
});

it('resolves a governorate alias that exists only in the table in a dry run', function () {
    $governorate = Kit::governorate('محافظة السهل');
    LookupAlias::query()->create(['type' => 'governorate', 'scope_id' => 0, 'alias' => 'السهل الشمالي', 'target_id' => $governorate->id]);
    $path = $this->kit->file([Kit::row(1, 'ياسر خالد منير قاسم', FakeNationalId::withChecksum(), null, null, 'السهل الشمالي')]);

    [, , $report] = $this->kit->run($path, ['--dry-run' => true]);

    expect($report['counters'])->toMatchArray(['governorate_by_column' => 1, 'governorate_unresolved' => 0])
        ->and(Person::query()->count())->toBe(0);
});

it('skips a person who was deleted from the registry and reports the serial', function () {
    $id = FakeNationalId::withChecksum();
    councilsPerson('أحمد سالم خليل البرغوثي', ['national_id' => $id])->delete();
    $path = $this->kit->file([Kit::row(7, 'أحمد سالم خليل البرغوثي', $id, FakePhone::local())]);

    [, , $report] = $this->kit->run($path);

    expect($report['problem_rows']['deleted_people'])->toBe(['7'])
        ->and(PersonRole::count())->toBe(0)->and(Person::withTrashed()->count())->toBe(1);
});

it('writes nothing the second time', function () {
    Kit::governorate('محافظة السهل');
    $id = FakeNationalId::withChecksum();
    $newId = FakeNationalId::withChecksum();
    councilsPerson('سامي خالد منير الصفدي', ['national_id' => $id, 'address' => null]);
    $path = $this->kit->file([
        Kit::row(1, 'سامي خالد منير الحداد', $id, FakePhone::local(), 'خيمة 5'),
        Kit::row(2, 'ليلى حسن أحمد النجار', $newId, FakePhone::local(), 'خيمة 6', 'محافظة السهل'),
    ]);
    $this->kit->run($path);
    $before = councilsCounts();
    $version = DataVersion::current();
    $people = Person::query()->orderBy('id')->get(['id', 'phone_primary', 'phone_secondary', 'address', 'other_names', 'updated_at'])->toArray();

    [$code, , $report] = $this->kit->run($path);

    expect($code)->toBe(0)
        ->and(councilsCounts())->toBe($before)->and(DataVersion::current())->toBe($version)
        ->and(Person::query()->orderBy('id')->get(['id', 'phone_primary', 'phone_secondary', 'address', 'other_names', 'updated_at'])->toArray())->toBe($people)
        ->and($report['counters'])->toMatchArray(['people_created' => 0, 'names_added' => 0, 'phones_changed' => 0, 'addresses_filled' => 0, 'roles_added' => 0, 'records_written' => 0]);
});

it('audits every created and changed person, records the run and bumps the data version once', function () {
    Kit::governorate('محافظة السهل');
    $id = FakeNationalId::withChecksum();
    $newId = FakeNationalId::withChecksum();
    $existing = councilsPerson('سامي خالد منير الصفدي', ['national_id' => $id, 'address' => null]);
    $path = $this->kit->file([
        Kit::row(1, 'سامي خالد منير الحداد', $id, FakePhone::local(), 'خيمة 5'),
        Kit::row(2, 'ليلى حسن أحمد النجار', $newId, FakePhone::local(), 'خيمة 6', 'محافظة السهل'),
    ]);
    $version = DataVersion::current();
    $auditBefore = Activity::query()->count();

    $this->kit->run($path);

    $created = Person::query()->where('national_id', $newId)->firstOrFail();
    $run = ImportRun::query()->firstOrFail();

    expect(DataVersion::current())->toBe($version + 1)
        ->and(Activity::query()->where('log_name', 'person')->where('event', 'created')->where('subject_id', $created->id)->count())->toBe(1)
        ->and(Activity::query()->where('log_name', 'person')->where('event', 'updated')->where('subject_id', $existing->id)->count())->toBeGreaterThanOrEqual(2)
        ->and(Activity::query()->where('log_name', 'import')->count())->toBe(1)
        ->and(Activity::query()->count())->toBeGreaterThan($auditBefore)
        ->and($run->persons_created)->toBe(1)->and($run->persons_merged)->toBe(1)->and($run->rows_read)->toBe(2)
        ->and(SourceRecord::query()->where('source', 'councils')->where('import_run_id', $run->id)->count())->toBe(2)
        ->and(SourceRecord::query()->where('person_id', $created->id)->value('outcome'))->toBe('created');
});

it('reads the columns by their header text in any order and with the other hamza', function () {
    $id = FakeNationalId::withChecksum();
    $person = councilsPerson('سامي خالد منير الصفدي', ['national_id' => $id, 'phone_primary' => null, 'address' => null]);
    $phone = FakePhone::local();
    $path = $this->kit->file(
        [[Kit::number($id), (int) $phone, 'سامي خالد منير الحداد', 'خيمة 5', 9]],
        ['رقم  الهوية', 'رقم الجوال', 'الاسم رباعي', 'مكان النزوح', 'الرقم'],
    );

    [$code, , $report] = $this->kit->run($path);

    expect($code)->toBe(0)->and($report['counters']['governorate_unresolved'])->toBe(0)
        ->and($person->refresh()->phone_primary)->toBe($phone)->and($person->address)->toBe('خيمة 5')
        ->and($person->other_names)->toBe(['سامي خالد منير الحداد']);
});

it('refuses a file with no id column and writes nothing', function () {
    $path = $this->kit->file([[1, 'ليلى حسن أحمد النجار', (int) FakePhone::local()]], ['الرقم', 'الإسم رباعي', 'رقم الجوال']);
    $before = councilsCounts();

    [$code, $output] = $this->kit->run($path);

    expect($code)->toBe(1)->and($output)->toContain('رقم الهوية')->and(councilsCounts())->toBe($before);
});

it('refuses a source other than councils and a file that is not a workbook', function () {
    $path = $this->kit->file([]);
    $text = tempnam(sys_get_temp_dir(), 'not-a-workbook');
    file_put_contents($text, 'plain text');

    try {
        expect($this->kit->run($path, ['--source' => 'main'])[0])->toBe(1)
            ->and($this->kit->run($text)[0])->toBe(1);
    } finally {
        unlink($text);
    }
});
