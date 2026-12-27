<?php

use App\Enums\AuditEvent;
use App\Enums\PersonSource;
use App\Enums\SavedListKind;
use App\Enums\SavedListLinkSource;
use App\Enums\SavedListWaitReason;
use App\Models\Person;
use App\Models\SavedList;
use App\Models\SavedListRow;
use App\Models\User;
use App\Services\Lookups\LookupMapCache;
use App\Services\SavedListImportService;
use App\Services\SheetCheck\SheetCheckOptions;
use App\Support\ArabicNormalizer;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CommittedData;
use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;
use Tests\Support\FakeViteManifest;
use Tests\Support\NameSearchProbe;

// InnoDB FULLTEXT only sees committed rows, so the search for an added person cannot run in a rolled-back transaction.
uses(DatabaseTruncation::class);

afterAll(fn () => CommittedData::purge());

beforeEach(function () {
    CommittedData::track();
    FakeViteManifest::install();
    app(LookupMapCache::class)->forgetAll();
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});
afterEach(fn () => FakeViteManifest::remove());

const SAVED_NEW = 'نادر بسام وليد الطويل';
const SAVED_OTHER = 'فادي جمال عادل الصفار';

/** @param  list<list<string>>  $rows  name, id, phone, date */
function savedListFile(array $rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'sl-save');
    $writer = new Writer;
    $writer->openToFile($path);
    foreach ([['الاسم', 'رقم الهوية', 'الجوال', 'تاريخ الاستشهاد'], ...$rows] as $row) {
        $writer->addRow(Row::fromValues($row));
    }
    $writer->close();

    return $path;
}

/** Previews the file and saves what was shown. */
function savedListSave(User $user, string $path, string $name = 'كشف تجريبي'): SavedList
{
    $service = app(SavedListImportService::class);
    $preview = $service->preview($path, SavedListKind::Martyrs, new SheetCheckOptions, $user);
    $options = new SheetCheckOptions(fileHash: $preview['file_sha256']);

    return $service->save($path, $name, SavedListKind::Martyrs, $options, $preview['token'], 'list.xlsx', $user);
}

function savedListPerson(string $name, array $attributes = []): Person
{
    return Person::factory()->create(['full_name' => $name, 'search_name' => ArabicNormalizer::forSearch($name), ...$attributes]);
}

/** @return array<int, SavedListRow> by Excel row */
function savedListRows(SavedList $list): array
{
    return $list->rows()->get()->keyBy('row_number')->all();
}

/** @param  Closure(): mixed  $save */
function savedListErrors(Closure $save): array
{
    try {
        $save();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

it('writes nothing on a preview', function () {
    $path = savedListFile([[SAVED_NEW, FakeNationalId::withChecksum(), '', '2024-05-01']]);

    $preview = app(SavedListImportService::class)->preview($path, SavedListKind::Martyrs, new SheetCheckOptions, $this->user);

    expect($preview['summary']['added'])->toBe(1)
        ->and($preview['samples']['added'][0]['name'])->toBe(SAVED_NEW)
        ->and($preview['saved_in'])->toBeNull()
        ->and(SavedList::query()->count())->toBe(0)
        ->and(Person::query()->count())->toBe(0)
        ->and(Activity::query()->count())->toBe(0);
});

it('links, adds and leaves waiting, ties a repeated row to the added person and changes nobody', function () {
    $id = FakeNationalId::withChecksum();
    $known = savedListPerson('محمد احمد سالم النجار', ['national_id' => FakeNationalId::withChecksum(), 'phone_primary' => null]);
    $before = $known->fresh()->getAttributes();
    $phone = FakePhone::local();

    $list = savedListSave($this->user, savedListFile([
        [$known->full_name, $known->national_id, FakePhone::local(), ''],
        [SAVED_NEW, $id, $phone, '2024-05-01'],
        [SAVED_NEW, $id, '', ''],
        ['رامز العكر', '', '', ''],
    ]));

    $rows = savedListRows($list);
    $added = Person::query()->where('national_id', $id)->sole();
    expect($rows[2]->person_id)->toBe($known->id)
        ->and($rows[2]->link_source)->toBe(SavedListLinkSource::Id)
        ->and($rows[3]->person_id)->toBe($added->id)
        ->and($rows[3]->link_source)->toBe(SavedListLinkSource::Added)
        ->and($rows[3]->event_date?->format('Y-m-d'))->toBe('2024-05-01')
        ->and($rows[4]->person_id)->toBe($added->id)
        ->and($rows[4]->link_source)->toBe(SavedListLinkSource::Id)
        ->and($rows[5]->wait_reason)->toBe(SavedListWaitReason::ShortName)
        ->and($added->source)->toBe(PersonSource::Import)
        ->and($added->phone_primary)->toBe($phone)
        ->and(Person::query()->count())->toBe(2)
        ->and($known->fresh()->getAttributes())->toBe($before);
});

it('leaves the signers below a martyrs list waiting and adds only the people', function () {
    $list = savedListSave($this->user, savedListFile([
        [SAVED_NEW, FakeNationalId::withChecksum(), '', '2024-05-01'],
        [SAVED_OTHER, FakeNationalId::withChecksum(), '', '2024-05-02'],
        ['رامي فؤاد النموذج', '', '', ''],
        ['ليلى حسن العينة', '', '', ''],
    ]));

    $rows = savedListRows($list);
    expect($rows[4]->wait_reason)->toBe(SavedListWaitReason::NameOnly)
        ->and($rows[4]->person_id)->toBeNull()
        ->and($rows[5]->wait_reason)->toBe(SavedListWaitReason::NameOnly)
        ->and($rows[5]->person_id)->toBeNull()
        ->and(Person::query()->orderBy('id')->pluck('full_name')->all())->toBe([SAVED_NEW, SAVED_OTHER]);
});

it('audits a save once, with counts and no name of a person', function () {
    $list = savedListSave($this->user, savedListFile([[SAVED_NEW, '', '', ''], ['رامز العكر', '', '', '']]));

    $entry = Activity::query()->where('event', AuditEvent::Imported->value)->sole();
    expect($entry->subject_id)->toBe($list->id)
        ->and($entry->properties->toArray())->toEqual([
            'kind' => SavedListKind::Martyrs->label(), 'rows' => 2, 'linked' => 0, 'added' => 1, 'waiting' => 1, 'ignored' => 0,
        ]);
});

it('leaves only the row of a person who cannot be added waiting', function () {
    Person::created(function (Person $person): void {
        $person->full_name !== SAVED_NEW || throw ValidationException::withMessages(['full_name' => 'x']);
    });

    $list = savedListSave($this->user, savedListFile([[SAVED_NEW, '', '', ''], [SAVED_OTHER, '', '', '']]));

    $rows = savedListRows($list);
    expect($rows[2]->wait_reason)->toBe(SavedListWaitReason::AddFailed)
        ->and($rows[2]->person_id)->toBeNull()
        ->and($rows[3]->link_source)->toBe(SavedListLinkSource::Added)
        ->and(Person::query()->pluck('full_name')->all())->toBe([SAVED_OTHER]);
});

it('stores nothing when the save breaks half way', function () {
    Person::created(function (Person $person): void {
        $person->full_name !== SAVED_OTHER || throw new RuntimeException('broken');
    });
    $path = savedListFile([[SAVED_NEW, '', '', ''], [SAVED_OTHER, '', '', '']]);

    expect(fn () => savedListSave($this->user, $path))->toThrow(RuntimeException::class)
        ->and(SavedList::query()->count())->toBe(0)
        ->and(SavedListRow::query()->count())->toBe(0)
        ->and(Person::query()->count())->toBe(0)
        ->and(Activity::query()->count())->toBe(0);
});

it('tells a saved sheet and a taken name by their own messages', function () {
    $path = savedListFile([[SAVED_NEW, '', '', '']]);
    savedListSave($this->user, $path);

    expect(savedListErrors(fn () => savedListSave($this->user, $path, 'كشف آخر')))
        ->toBe(['file' => [__('saved_lists.errors.already_saved', ['name' => 'كشف تجريبي'])]])
        ->and(savedListErrors(fn () => savedListSave($this->user, savedListFile([[SAVED_OTHER, '', '', '']]))))
        ->toBe(['name' => [__('saved_lists.errors.name_taken')]])
        ->and(SavedList::query()->count())->toBe(1);
});

it('refuses a token that is not the one of the answer', function () {
    $path = savedListFile([[SAVED_NEW, '', '', '']]);
    $save = fn () => app(SavedListImportService::class)->save(
        $path, 'كشف تجريبي', SavedListKind::Martyrs, new SheetCheckOptions, str_repeat('a', 64), 'list.xlsx', $this->user,
    );

    expect(savedListErrors($save))->toBe(['token' => [__('saved_lists.errors.stale')]])
        ->and(Person::query()->count())->toBe(0);
});

it('adds people the name search of the app finds', function () {
    savedListSave($this->user, savedListFile([[SAVED_NEW, '', '', '']]));

    expect(NameSearchProbe::idsFor($this, SAVED_NEW))->toContain(Person::query()->sole()->id);
});
