<?php

use App\Enums\SavedListKind;
use App\Enums\SavedListLinkSource;
use App\Models\Person;
use App\Models\SavedList;
use App\Models\SavedListRow;
use App\Services\SavedListRowService;
use App\Services\SavedLists\MartyrLookup;
use App\Services\SavedListService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\CaseStudyFormInput;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

/** A row of its own list that is tied to the person. */
function martyrRow(Person $person, string $listName, ?string $date = null, SavedListKind $kind = SavedListKind::Martyrs): SavedListRow
{
    $list = SavedList::query()->create(['name' => $listName, 'name_key' => $listName, 'kind' => $kind]);
    $file = $list->files()->create(['file_sha256' => hash('sha256', $listName), 'sheet_index' => 0, 'file_name' => 'list.xlsx']);

    return $list->rows()->create([
        'saved_list_file_id' => $file->id, 'row_number' => 2, 'name' => $person->full_name, 'event_date' => $date,
        'person_id' => $person->id, 'link_source' => SavedListLinkSource::Id,
    ]);
}

it('knows nobody as a martyr from a general list', function () {
    $person = Person::factory()->create();
    martyrRow($person, 'كشف عام', '2024-05-01', SavedListKind::General);

    expect(app(MartyrLookup::class)->of($person->id))->toBeNull();
});

it('takes the earliest date and names each list once', function () {
    $person = Person::factory()->create();
    $first = martyrRow($person, 'كشف أول');
    $second = martyrRow($person, 'كشف ثان', '2024-05-01');
    $first->savedList->rows()->create([
        'saved_list_file_id' => $first->saved_list_file_id, 'row_number' => 3, 'event_date' => '2024-06-02',
        'person_id' => $person->id, 'link_source' => SavedListLinkSource::Id,
    ]);

    expect(app(MartyrLookup::class)->of($person->id))->toBe([
        'date' => '01-05-2024',
        'lists' => [
            ['id' => $first->saved_list_id, 'row_id' => $first->id, 'name' => 'كشف أول', 'date' => '02-06-2024'],
            ['id' => $second->saved_list_id, 'row_id' => $second->id, 'name' => 'كشف ثان', 'date' => '01-05-2024'],
        ],
    ]);
});

it('shows the martyrdom on the person page and in the lookup of the case form', function () {
    $person = Person::factory()->create();
    martyrRow($person, 'كشف أول', '2024-05-01');

    $this->actingAs(CaseStudyFormInput::user(['persons.view']))->get(route('persons.show', $person))
        ->assertInertia(fn (Assert $page) => $page->where('person.martyr.date', '01-05-2024'));
    $this->actingAs(CaseStudyFormInput::user(['case_studies.create']))
        ->postJson(route('case-studies.lookup-person'), ['national_id' => $person->national_id])
        ->assertJsonPath('martyr.date', '01-05-2024')
        ->assertJsonPath('martyr.lists.0.name', 'كشف أول');
});

it('stops calling somebody a martyr once the row is unlinked or the list is gone', function () {
    $this->actingAs(CaseStudyFormInput::user([]));
    $person = Person::factory()->create();
    $first = martyrRow($person, 'كشف أول');
    $second = martyrRow($person, 'كشف ثان');

    app(SavedListRowService::class)->unlink($first->saved_list_id, $first->id);
    expect(app(MartyrLookup::class)->of($person->id)['lists'])->toHaveCount(1);

    app(SavedListService::class)->delete($second->saved_list_id);
    expect(app(MartyrLookup::class)->of($person->id))->toBeNull();
});
