<?php

use App\Enums\AuditEvent;
use App\Enums\PersonSource;
use App\Enums\SavedListLinkSource;
use App\Enums\SavedListWaitReason;
use App\Models\Governorate;
use App\Models\Person;
use App\Models\Region;
use App\Models\SavedList;
use App\Models\SavedListRow;
use App\Models\User;
use App\Services\Lookups\LookupMapCache;
use App\Services\SavedListRowService;
use App\Services\SavedLists\SavedListPersonWriter;
use App\Services\SavedListService;
use App\Support\ArabicNormalizer;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\FakeNationalId;
use Tests\Support\SheetRules;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(LookupMapCache::class)->forgetAll();
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->service = app(SavedListRowService::class);
});

const ACTION_NAME = 'نادر بسام وليد الطويل';

/** A waiting row of its own list. */
function actionRow(array $attributes = [], string $listName = 'كشف تجريبي'): SavedListRow
{
    $list = SavedList::query()->create(['name' => $listName, 'name_key' => ArabicNormalizer::forSearch($listName)]);
    $file = $list->files()->create(['file_sha256' => hash('sha256', $listName), 'sheet_index' => 0, 'file_name' => 'list.xlsx']);
    $name = $attributes['name'] ?? ACTION_NAME;

    return $list->rows()->create([
        'saved_list_file_id' => $file->id, 'row_number' => 2, 'name' => $name,
        'search_name' => ArabicNormalizer::forSearch($name), 'wait_reason' => SavedListWaitReason::ShortName,
        ...$attributes,
    ]);
}

function actionPerson(array $attributes = [], string $name = 'محمد احمد سالم النجار'): Person
{
    return Person::factory()->create(['full_name' => $name, 'search_name' => ArabicNormalizer::forSearch($name), ...$attributes]);
}

/**
 * The row as it stands, with the given values corrected.
 *
 * @param  array<string, string|null>  $values
 */
function actionEdit(SavedListRow $row, array $values): void
{
    $stored = $row->fresh();
    $now = ['event_date' => $stored->event_date?->format('Y-m-d')];
    foreach ([
        'name', 'national_id_text', 'phone_text', 'phone_secondary_text', 'governorate_text', 'sector_text',
        'region_text', 'task_text', 'gender_text',
    ] as $column) {
        $now[$column] = $stored->getAttribute($column);
    }

    app(SavedListRowService::class)->edit($row->saved_list_id, $row->id, [...$now, ...$values], auth()->user());
}

/** @param  Closure(): mixed  $action */
function actionErrors(Closure $action): array
{
    try {
        $action();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

/** @return list<array<string, mixed>> the properties of the entries of the list, oldest first */
function actionAudit(SavedListRow $row): array
{
    return Activity::query()->where('subject_type', SavedList::class)->where('subject_id', $row->saved_list_id)
        ->where('event', AuditEvent::Updated->value)->orderBy('id')->get()
        ->map(fn (Activity $entry): array => $entry->properties->toArray())->all();
}

it('ties a waiting row to a person once, without changing the person', function () {
    $row = actionRow();
    $person = actionPerson();
    $before = $person->fresh()->getAttributes();

    $this->service->link($row->saved_list_id, $row->id, $person->id);

    expect($row->fresh()->link_source)->toBe(SavedListLinkSource::User)
        ->and($row->fresh()->wait_reason)->toBeNull()
        ->and($person->fresh()->getAttributes())->toBe($before)
        ->and(actionAudit($row))->toEqual([['action' => 'link', 'row' => 2, 'person_id' => $person->id]])
        ->and(actionErrors(fn () => $this->service->link($row->saved_list_id, $row->id, $person->id)))
        ->toBe(['row' => [__('saved_lists.errors.row_linked')]]);
});

it('does not tie a row to a deleted person', function () {
    $row = actionRow();
    $person = actionPerson();
    $person->delete();

    expect(actionErrors(fn () => $this->service->link($row->saved_list_id, $row->id, $person->id)))
        ->toBe(['person_id' => [__('saved_lists.errors.person_gone')]])
        ->and($row->fresh()->person_id)->toBeNull();
});

it('adds the person of a row with the ID of the file', function () {
    $id = FakeNationalId::withChecksum();
    $row = actionRow(['national_id' => $id, 'national_id_text' => $id]);

    $this->service->addPerson($row->saved_list_id, $row->id, true, false, $this->user);

    $person = Person::query()->sole();
    expect($person->national_id)->toBe($id)
        ->and($person->source)->toBe(PersonSource::Import)
        ->and($row->fresh()->person_id)->toBe($person->id)
        ->and($row->fresh()->link_source)->toBe(SavedListLinkSource::Added);
});

it('adds somebody whose ID is held only without it, and only once it is confirmed', function () {
    $holder = actionPerson(['national_id' => FakeNationalId::withChecksum()]);
    $row = actionRow(['national_id' => $holder->national_id, 'national_id_text' => $holder->national_id]);
    $add = fn (bool $withId, bool $confirmed): array => actionErrors(
        fn () => $this->service->addPerson($row->saved_list_id, $row->id, $withId, $confirmed, $this->user),
    );

    $choices = $this->service->candidates($row->saved_list_id, $row->id, $this->user)['add'];

    expect($choices)->toBe(['with_id' => false, 'without_id' => true, 'holder' => $holder->full_name, 'blocked' => null])
        ->and($add(true, false))->toBe(['row' => [__('saved_lists.errors.id_held')]])
        ->and($add(false, false))->toBe(['row' => [__('saved_lists.errors.confirm')]])
        ->and($add(false, true))->toBe([]);

    $added = $row->fresh();
    expect($added->link_source)->toBe(SavedListLinkSource::Added)
        ->and($added->person_id)->not->toBeNull()->not->toBe($holder->id)
        ->and($added->person->national_id)->toBeNull();
});

it('adds nobody under a name of one word', function () {
    $row = actionRow(['name' => 'نادر']);

    expect(actionErrors(fn () => $this->service->addPerson($row->saved_list_id, $row->id, true, false, $this->user)))
        ->toBe(['row' => [__('saved_lists.errors.not_addable')]])
        ->and(Person::query()->count())->toBe(0);
});

it('finds a person for a row by the ID', function () {
    $row = actionRow();
    $person = actionPerson(['national_id' => FakeNationalId::withChecksum()]);

    $found = $this->service->search($row->saved_list_id, $row->id, $person->national_id);

    expect(array_column($found['results'], 'person_id'))->toBe([$person->id]);
});

it('lists nobody for a text the search cannot read, and says why', function (string $q, string $error) {
    $row = actionRow();
    actionPerson();

    expect($this->service->search($row->saved_list_id, $row->id, $q))
        ->toBe(['results' => [], 'hint' => __("persons.errors.{$error}")]);
})->with([
    'one letter' => ['م', 'name_too_short'],
    'fourteen digits' => ['12345678901234', 'invalid_number'], // @fake-pii
]);

it('says how many more there are than the first 25 it shows', function () {
    $row = actionRow();
    foreach (range(1, 26) as $number) {
        actionPerson(['national_id' => '7100000'.sprintf('%02d', $number)]);
    }

    $found = $this->service->search($row->saved_list_id, $row->id, '7100000');

    expect($found['results'])->toHaveCount(25)
        ->and($found['hint'])->toBe(__('saved_lists.search.more', ['shown' => 25, 'total' => '26']));
});

it('gives no hint when every match is shown', function () {
    $row = actionRow();
    actionPerson(['national_id' => '710000001']); // @fake-pii

    expect($this->service->search($row->saved_list_id, $row->id, '7100000')['hint'])->toBeNull();
});

it('empties the cell as written together with a date the user empties', function () {
    $row = actionRow(['event_date' => '2024-03-05', 'event_date_text' => '05-03-2024']);

    actionEdit($row, ['event_date' => null]);

    $shown = app(SavedListService::class)->show($row->saved_list_id, ['q' => null, 'status' => null, 'aid' => null, 'per_page' => 50], $this->user);
    expect($row->fresh()->event_date)->toBeNull()
        ->and($row->fresh()->event_date_text)->toBeNull()
        ->and($shown['rows']['data'][0]['event_date_text'])->toBeNull();
});

it('keeps an unread text when a row without a date is saved without one', function () {
    $row = actionRow(['event_date_text' => '2024']);

    actionEdit($row, ['event_date' => null]);

    expect($row->fresh()->event_date_text)->toBe('2024')
        ->and(actionAudit($row))->toBe([]);
});

it('asks to open the row again when nobody holds its ID any more', function () {
    $id = FakeNationalId::withChecksum();
    $row = actionRow(['national_id' => $id, 'national_id_text' => $id]);

    expect(actionErrors(fn () => $this->service->addPerson($row->saved_list_id, $row->id, false, true, $this->user)))
        ->toBe(['row' => [__('saved_lists.errors.row_stale')]])
        ->and(Person::query()->count())->toBe(0);
});

it('unties, redates and removes a row, and leaves the person', function () {
    $person = actionPerson();
    $row = actionRow(['person_id' => $person->id, 'link_source' => SavedListLinkSource::Id, 'wait_reason' => null]);

    $this->service->unlink($row->saved_list_id, $row->id);
    expect($row->fresh()->wait_reason)->toBe(SavedListWaitReason::Unlinked)
        ->and($row->fresh()->link_source)->toBeNull();

    actionEdit($row, ['event_date' => '2024-05-01']);
    expect($row->fresh()->event_date?->format('Y-m-d'))->toBe('2024-05-01');

    $this->service->remove($row->saved_list_id, $row->id);
    expect($row->fresh())->toBeNull()
        ->and($person->fresh()->trashed())->toBeFalse()
        ->and(array_column(actionAudit($row), 'action'))->toBe(['unlink', 'edit', 'remove']);
});

it('matches a waiting row again once it is corrected, but not one the user unlinked', function () {
    $person = actionPerson(['national_id' => FakeNationalId::withChecksum()]);
    $waiting = actionRow(['name' => $person->full_name]);
    $unlinked = actionRow(['name' => $person->full_name, 'wait_reason' => SavedListWaitReason::Unlinked], 'كشف آخر');

    actionEdit($waiting, ['national_id_text' => $person->national_id]);
    actionEdit($unlinked, ['national_id_text' => $person->national_id]);

    expect($waiting->fresh()->person_id)->toBe($person->id)
        ->and($waiting->fresh()->link_source)->toBe(SavedListLinkSource::Id)
        ->and($unlinked->fresh()->person_id)->toBeNull()
        ->and($unlinked->fresh()->wait_reason)->toBe(SavedListWaitReason::Unlinked);
});

it('answers not found for a row of another list', function () {
    $row = actionRow();
    $other = actionRow([], 'كشف آخر');

    $this->service->remove($other->saved_list_id, $row->id);
})->throws(ModelNotFoundException::class);

it('deletes a list with its rows and nobody else, and records counts only', function () {
    $person = actionPerson();
    $row = actionRow(['person_id' => $person->id, 'link_source' => SavedListLinkSource::Added, 'wait_reason' => null]);

    app(SavedListService::class)->delete($row->saved_list_id);

    $entry = Activity::query()->where('event', AuditEvent::Deleted->value)->where('subject_type', SavedList::class)->sole();
    expect(SavedList::query()->count())->toBe(0)
        ->and(SavedListRow::query()->count())->toBe(0)
        ->and($person->fresh()->trashed())->toBeFalse()
        ->and($entry->properties->toArray())->toEqual(['rows' => 1, 'ok' => 1, 'differs' => 0, 'missing' => 0, 'choose' => 0]);
});

it('renames a list to a free name only', function () {
    $row = actionRow();
    actionRow([], 'كشف آخر');
    $lists = app(SavedListService::class);

    expect(actionErrors(fn () => $lists->rename($row->saved_list_id, 'كشف آخر')))
        ->toBe(['name' => [__('saved_lists.errors.name_taken')]]);

    $lists->rename($row->saved_list_id, 'كشف جديد');
    expect($row->savedList()->sole()->name)->toBe('كشف جديد');
});

it('keeps a cut name cut when another value is edited', function () {
    $row = actionRow(['cut_fields' => ['name'], 'wait_reason' => SavedListWaitReason::NameCut]);

    actionEdit($row, ['phone_text' => '0590000001']); // @fake-pii

    expect($row->fresh()->wait_reason)->toBe(SavedListWaitReason::NameCut);
});

it('matches a row tied by name again when its name is corrected', function () {
    $first = actionPerson();
    $second = actionPerson([], 'وليد سالم فؤاد الصفار');
    $row = actionRow([
        'name' => $first->full_name, 'person_id' => $first->id, 'link_source' => SavedListLinkSource::Name,
        'wait_reason' => null,
    ]);

    actionEdit($row, ['name' => $second->full_name]);

    expect($row->fresh()->person_id)->toBe($second->id)
        ->and($row->fresh()->link_source)->toBe(SavedListLinkSource::Name);
});

it('keeps the person of a row whose link does not rest on its name, and shows the other name', function (SavedListLinkSource $source) {
    $person = actionPerson();
    $row = actionRow([
        'name' => $person->full_name, 'person_id' => $person->id, 'link_source' => $source, 'wait_reason' => null,
    ]);

    actionEdit($row, ['name' => ACTION_NAME]);

    expect($row->fresh()->person_id)->toBe($person->id)
        ->and($row->fresh()->diff_fields)->toBe(['name']);
})->with([SavedListLinkSource::Id, SavedListLinkSource::User, SavedListLinkSource::Added]);

it('adds a person without the region that is outside their governorate', function () {
    $governorate = Governorate::factory()->create(['name' => 'الأفق', 'name_normalized' => ArabicNormalizer::forSearch('الأفق')]);
    Region::factory()->create(['name' => 'الليمون', 'name_normalized' => ArabicNormalizer::forSearch('الليمون')]);
    $row = SheetRules::row(2, ACTION_NAME, null, ['governorateText' => 'الأفق', 'regionText' => 'الليمون']);

    $person = app(SavedListPersonWriter::class)->add($row, null, false);

    expect($person->governorate_id)->toBe($governorate->id)
        ->and($person->sector_id)->toBeNull()
        ->and($person->region_id)->toBeNull();
});
