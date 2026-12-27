<?php

use App\Enums\AuditEvent;
use App\Enums\Gender;
use App\Enums\SavedListLinkSource;
use App\Enums\SavedListWaitReason;
use App\Models\Person;
use App\Models\SavedList;
use App\Models\SavedListRow;
use App\Models\User;
use App\Repositories\Contracts\SavedListRepository;
use App\Services\Lookups\LookupMapCache;
use App\Services\SavedListDifferenceService;
use App\Support\ArabicNormalizer;
use App\Support\PhoneNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(LookupMapCache::class)->forgetAll();
    $this->actingAs(User::factory()->create());
    $this->service = app(SavedListDifferenceService::class);
    $this->list = SavedList::query()->create(['name' => 'كشف الفروق', 'name_key' => 'كشف الفروق']);
    $this->file = $this->list->files()->create(['file_sha256' => str_repeat('a', 64), 'sheet_index' => 0, 'file_name' => 'list.xlsx']);
});

const DIFF_PHONE = '0590000001'; // @fake-pii
const DIFF_OTHER_PHONE = '0590000002'; // @fake-pii

/**
 * A row tied by ID to a person of its own.
 *
 * @param  array<string, mixed>  $person
 * @param  array<string, mixed>  $row
 */
function diffRow(int $number, array $person, array $row): SavedListRow
{
    $name = "محمد احمد سالم النجار{$number}";
    $held = Person::factory()->create(['full_name' => $name, 'search_name' => ArabicNormalizer::forSearch($name), ...$person]);

    return test()->list->rows()->create([
        'saved_list_file_id' => test()->file->id, 'row_number' => $number, 'name' => $name,
        'search_name' => ArabicNormalizer::forSearch($name), 'person_id' => $held->id,
        'link_source' => SavedListLinkSource::Id, 'diff_fields' => ['phone_primary'], ...$row,
    ]);
}

/** @param  Closure(): mixed  $action */
function diffErrors(Closure $action): array
{
    try {
        $action();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

function diffPhone(SavedListRow $row): ?string
{
    return PhoneNormalizer::normalize((string) $row->person()->sole()->phone_primary);
}

it('tells what differs, field by field, and nothing about an empty cell', function () {
    $row = diffRow(2, ['phone_primary' => DIFF_PHONE, 'gender' => Gender::Male], [
        'phone_text' => DIFF_OTHER_PHONE, 'gender_text' => Gender::Female->label(),
    ]);

    $fields = $this->service->differences($this->list->id, $row->id)['fields'];

    expect(array_column($fields, 'field'))->toBe(['phone_primary', 'gender'])
        ->and($fields[1]['file'])->toBe(Gender::Female->label())
        ->and($fields[1]['structure'])->toBe(Gender::Male->label())
        ->and($fields[1]['can_apply'])->toBeTrue();
});

it('adopts the chosen value of the file and settles the row', function () {
    $row = diffRow(2, ['phone_primary' => DIFF_PHONE], ['phone_text' => DIFF_OTHER_PHONE]);

    $this->service->settle($this->list->id, $row->id, ['phone_primary']);

    $entry = Activity::query()->where('subject_type', SavedList::class)->where('event', AuditEvent::Updated->value)->sole();
    expect(diffPhone($row))->toBe(PhoneNormalizer::normalize(DIFF_OTHER_PHONE))
        ->and($row->fresh()->diff_fields)->toBeNull()
        ->and($entry->properties->toArray())->toEqual(['action' => 'apply', 'row' => 2, 'person_id' => $row->person_id]);
});

it('keeps the value of the structure when nothing is chosen', function () {
    $row = diffRow(2, ['phone_primary' => DIFF_PHONE], ['phone_text' => DIFF_OTHER_PHONE]);

    $this->service->settle($this->list->id, $row->id, []);

    expect(diffPhone($row))->toBe(PhoneNormalizer::normalize(DIFF_PHONE))
        ->and($row->fresh()->diff_fields)->toBeNull();
});

it('refuses a field that no longer differs, and a row without a person', function () {
    $row = diffRow(2, ['phone_primary' => DIFF_PHONE], ['phone_text' => DIFF_PHONE]);
    $waiting = diffRow(3, [], ['person_id' => null, 'link_source' => null, 'diff_fields' => null, 'wait_reason' => SavedListWaitReason::Unlinked]);

    expect(diffErrors(fn () => $this->service->settle($this->list->id, $row->id, ['phone_primary'])))
        ->toBe(['row' => [__('saved_lists.errors.row_stale')]])
        ->and(diffErrors(fn () => $this->service->settle($this->list->id, $waiting->id, [])))
        ->toBe(['row' => [__('saved_lists.errors.row_not_linked')]]);
});

it('fills only what the structure lacks, on every row', function () {
    $lacking = diffRow(2, ['phone_primary' => null], ['phone_text' => DIFF_OTHER_PHONE]);
    $differing = diffRow(3, ['phone_primary' => DIFF_PHONE], ['phone_text' => DIFF_OTHER_PHONE]);

    expect($this->service->fillAll($this->list->id))->toBe(['changed' => 1, 'left' => 1])
        ->and(diffPhone($lacking))->toBe(PhoneNormalizer::normalize(DIFF_OTHER_PHONE))
        ->and($lacking->fresh()->diff_fields)->toBeNull()
        ->and(diffPhone($differing))->toBe(PhoneNormalizer::normalize(DIFF_PHONE))
        ->and($differing->fresh()->diff_fields)->toBe(['phone_primary']);
});

it('keeps the structure on every row at once', function () {
    $row = diffRow(2, ['phone_primary' => DIFF_PHONE], ['phone_text' => DIFF_OTHER_PHONE]);

    expect($this->service->keepAll($this->list->id))->toBe(['count' => 1])
        ->and($row->fresh()->diff_fields)->toBeNull()
        ->and(diffPhone($row))->toBe(PhoneNormalizer::normalize(DIFF_PHONE));
});

it('notes differences only on rows that are still linked and still differ', function () {
    $settled = diffRow(2, [], ['diff_fields' => null]);
    $unlinked = diffRow(3, [], ['person_id' => null, 'link_source' => null, 'wait_reason' => SavedListWaitReason::Unlinked]);
    $open = diffRow(4, [], []);

    app(SavedListRepository::class)->setDifferences([$settled->id, $unlinked->id, $open->id], ['gender']);

    expect($settled->fresh()->diff_fields)->toBeNull()
        ->and($unlinked->fresh()->diff_fields)->toBe(['phone_primary'])
        ->and($open->fresh()->diff_fields)->toBe(['gender']);
});
