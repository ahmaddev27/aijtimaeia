<?php

use App\Enums\AuditEvent;
use App\Enums\PersonSource;
use App\Enums\SavedListLinkSource;
use App\Enums\SavedListWaitReason;
use App\Models\Person;
use App\Models\SavedList;
use App\Models\SavedListRow;
use App\Models\User;
use App\Services\Lookups\LookupMapCache;
use App\Services\SavedListImportService;
use App\Services\SavedListMissingService;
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
    foreach ([['الاسم', 'رقم الهوية', 'الجوال', 'التاريخ'], ...$rows] as $row) {
        $writer->addRow(Row::fromValues($row));
    }
    $writer->close();

    return $path;
}

/** Previews the file and saves what was shown. */
function savedListSave(User $user, string $path, string $name = 'كشف تجريبي'): SavedList
{
    $service = app(SavedListImportService::class);
    $preview = $service->preview($path, new SheetCheckOptions, $user);
    $options = new SheetCheckOptions(fileHash: $preview['file_sha256']);

    return $service->save($path, $name, $options, $preview['token'], 'list.xlsx', $user);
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

/** @return array{added: int, linked: int, left: int} */
function savedListAddMissing(SavedList $list, User $user): array
{
    return app(SavedListMissingService::class)->addMissing($list->id, $user);
}

it('writes nothing on a preview', function () {
    $path = savedListFile([[SAVED_NEW, FakeNationalId::withChecksum(), '', '2024-05-01']]);

    $preview = app(SavedListImportService::class)->preview($path, new SheetCheckOptions, $this->user);

    expect($preview['summary']['missing'])->toBe(1)
        ->and($preview['samples']['missing'][0]['name'])->toBe(SAVED_NEW)
        ->and($preview['saved_in'])->toBeNull()
        ->and(SavedList::query()->count())->toBe(0)
        ->and(Person::query()->count())->toBe(0)
        ->and(Activity::query()->count())->toBe(0);
});

it('finds everybody of a file that holds names only', function () {
    $first = savedListPerson(SAVED_NEW);
    $second = savedListPerson(SAVED_OTHER);

    $rows = savedListRows(savedListSave($this->user, savedListFile([[SAVED_NEW, '', '', ''], [SAVED_OTHER, '', '', '']])));

    expect($rows[2]->person_id)->toBe($first->id)
        ->and($rows[2]->link_source)->toBe(SavedListLinkSource::Name)
        ->and($rows[2]->diff_fields)->toBeNull()
        ->and($rows[3]->person_id)->toBe($second->id)
        ->and(Person::query()->count())->toBe(2);
});

it('saves without writing anything to the registry and notes what differs', function () {
    $known = savedListPerson('محمد احمد سالم النجار', ['national_id' => FakeNationalId::withChecksum(), 'phone_primary' => null]);
    $before = $known->fresh()->getAttributes();

    $rows = savedListRows(savedListSave($this->user, savedListFile([
        [$known->full_name, $known->national_id, FakePhone::local(), ''],
        [SAVED_NEW, FakeNationalId::withChecksum(), '', '2024-05-01'],
        ['رامز العكر', '', '', ''],
    ])));

    expect($rows[2]->link_source)->toBe(SavedListLinkSource::Id)
        ->and($rows[2]->diff_fields)->toBe(['phone_primary'])
        ->and($rows[3]->wait_reason)->toBe(SavedListWaitReason::NotInStructure)
        ->and($rows[3]->event_date?->format('Y-m-d'))->toBe('2024-05-01')
        ->and($rows[4]->wait_reason)->toBe(SavedListWaitReason::ShortName)
        ->and(Person::query()->count())->toBe(1)
        ->and($known->fresh()->getAttributes())->toBe($before);
});

it('adds the missing people once each, when asked', function () {
    $id = FakeNationalId::withChecksum();
    $phone = FakePhone::local();
    $list = savedListSave($this->user, savedListFile([[SAVED_NEW, $id, $phone, ''], [SAVED_NEW, $id, '', '']]));

    expect(savedListAddMissing($list, $this->user))->toBe(['added' => 1, 'linked' => 0, 'left' => 0]);

    $added = Person::query()->sole();
    $rows = savedListRows($list);
    expect($added->national_id)->toBe($id)
        ->and($added->source)->toBe(PersonSource::Import)
        ->and($added->phone_primary)->toBe($phone)
        ->and($rows[2]->person_id)->toBe($added->id)
        ->and($rows[2]->link_source)->toBe(SavedListLinkSource::Added)
        ->and($rows[3]->person_id)->toBe($added->id)
        ->and($rows[3]->wait_reason)->toBeNull();
});

it('links instead of adding somebody who reached the registry since the save', function () {
    $id = FakeNationalId::withChecksum();
    $list = savedListSave($this->user, savedListFile([[SAVED_NEW, $id, '', '']]));
    $person = savedListPerson(SAVED_NEW, ['national_id' => $id]);

    expect(savedListAddMissing($list, $this->user))->toBe(['added' => 0, 'linked' => 1, 'left' => 0])
        ->and(savedListRows($list)[2]->person_id)->toBe($person->id)
        ->and(Person::query()->count())->toBe(1);
});

it('leaves the signers below a list waiting and adds only the people', function () {
    $list = savedListSave($this->user, savedListFile([
        [SAVED_NEW, FakeNationalId::withChecksum(), '', '2024-05-01'],
        [SAVED_OTHER, FakeNationalId::withChecksum(), '', '2024-05-02'],
        ['رامي فؤاد النموذج', '', '', ''],
        ['ليلى حسن العينة', '', '', ''],
    ]));

    savedListAddMissing($list, $this->user);

    $rows = savedListRows($list);
    expect($rows[4]->wait_reason)->toBe(SavedListWaitReason::NameOnly)
        ->and($rows[5]->wait_reason)->toBe(SavedListWaitReason::NameOnly)
        ->and(Person::query()->orderBy('id')->pluck('full_name')->all())->toBe([SAVED_NEW, SAVED_OTHER]);
});

it('audits a save once, with counts and no name of a person', function () {
    $list = savedListSave($this->user, savedListFile([[SAVED_NEW, '', '', ''], ['رامز العكر', '', '', '']]));

    $entry = Activity::query()->where('event', AuditEvent::Imported->value)->sole();
    expect($entry->subject_id)->toBe($list->id)
        ->and($entry->properties->toArray())->toEqual([
            'rows' => 2, 'ok' => 0, 'differs' => 0, 'missing' => 1, 'choose' => 1, 'ignored' => 0,
        ]);
});

it('leaves only the row of a person who cannot be added waiting', function () {
    $list = savedListSave($this->user, savedListFile([[SAVED_NEW, '', '', ''], [SAVED_OTHER, '', '', '']]));
    Person::created(function (Person $person): void {
        $person->full_name !== SAVED_NEW || throw ValidationException::withMessages(['full_name' => 'x']);
    });

    expect(savedListAddMissing($list, $this->user))->toBe(['added' => 1, 'linked' => 0, 'left' => 1]);

    $rows = savedListRows($list);
    expect($rows[2]->wait_reason)->toBe(SavedListWaitReason::AddFailed)
        ->and($rows[3]->link_source)->toBe(SavedListLinkSource::Added)
        ->and(Person::query()->pluck('full_name')->all())->toBe([SAVED_OTHER]);
});

it('keeps the people added before a failure linked, and audits them', function () {
    $list = savedListSave($this->user, savedListFile([[SAVED_NEW, '', '', ''], [SAVED_OTHER, '', '', '']]));
    Person::created(function (Person $person): void {
        $person->full_name !== SAVED_OTHER || throw new RuntimeException('x');
    });

    expect(fn () => savedListAddMissing($list, $this->user))->toThrow(RuntimeException::class);

    $rows = savedListRows($list);
    $entry = Activity::query()->where('event', AuditEvent::Updated->value)->sole();
    expect($rows[2]->link_source)->toBe(SavedListLinkSource::Added)
        ->and($rows[3]->person_id)->toBeNull()
        ->and(Person::query()->pluck('full_name')->all())->toBe([SAVED_NEW])
        ->and($entry->properties->toArray())->toEqual(['action' => 'add_missing', 'added' => 1, 'linked' => 0, 'left' => 1]);
});

it('stores nothing when the save breaks half way', function () {
    Activity::creating(fn () => throw new RuntimeException('broken'));
    $path = savedListFile([[SAVED_NEW, '', '', '']]);

    expect(fn () => savedListSave($this->user, $path))->toThrow(RuntimeException::class)
        ->and(SavedList::query()->count())->toBe(0)
        ->and(SavedListRow::query()->count())->toBe(0);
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
        $path, 'كشف تجريبي', new SheetCheckOptions, str_repeat('a', 64), 'list.xlsx', $this->user,
    );

    expect(savedListErrors($save))->toBe(['token' => [__('saved_lists.errors.stale')]])
        ->and(SavedList::query()->count())->toBe(0);
});

it('adds people the name search of the app finds', function () {
    savedListAddMissing(savedListSave($this->user, savedListFile([[SAVED_NEW, '', '', '']])), $this->user);

    expect(NameSearchProbe::idsFor($this, SAVED_NEW))->toContain(Person::query()->sole()->id);
});
