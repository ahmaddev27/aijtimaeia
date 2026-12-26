<?php

use App\Enums\SavedListKind;
use App\Enums\SavedListLinkSource;
use App\Enums\SavedListWaitReason;
use App\Models\CaseStudy;
use App\Models\ExternalCase;
use App\Models\ExternalPerson;
use App\Models\Governorate;
use App\Models\Person;
use App\Models\SavedList;
use App\Services\SavedListRowService;
use App\Services\SavedLists\SavedListAidReader;
use App\Services\SavedListService;
use App\Support\ArabicNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CaseStudyFormInput;

uses(RefreshDatabase::class);

function aidStudyFor(Person $person): void
{
    CaseStudy::factory()->disbursed()->create(['person_id' => $person->id, 'disbursed_at' => '2026-03-10 09:00:00']);
}

/** A disbursed humanitarian case of somebody who has the ID of the person. */
function aidHumanitarianFor(Person $person): void
{
    $governorate = Governorate::factory()->create();
    $external = ExternalPerson::factory()->create(['national_id' => $person->national_id, 'governorate_id' => $governorate->id]);
    ExternalCase::factory()->disbursed()->create(['external_person_id' => $external->id, 'governorate_id' => $governorate->id]);
}

/** @param  list<Person>  $people */
function aidList(array $people): SavedList
{
    $list = SavedList::query()->create(['name' => 'كشف تجريبي', 'name_key' => 'كشف تجريبي', 'kind' => SavedListKind::General]);
    $file = $list->files()->create(['file_sha256' => hash('sha256', 'aid'), 'sheet_index' => 0, 'file_name' => 'list.xlsx']);
    foreach ($people as $index => $person) {
        $list->rows()->create([
            'saved_list_file_id' => $file->id, 'row_number' => $index + 2, 'name' => $person->full_name,
            'person_id' => $person->id, 'link_source' => SavedListLinkSource::Id,
        ]);
    }

    return $list;
}

/** @return list<int> the people of the rows of the page */
function aidPagePeople(SavedList $list, ?string $aid): array
{
    $user = CaseStudyFormInput::user(['case_studies.view']);
    $props = app(SavedListService::class)->show($list->id, ['q' => null, 'status' => null, 'aid' => $aid, 'per_page' => 50], $user);

    return array_map(fn (array $row): int => $row['person']['id'], $props['rows']['data']);
}

it('counts the payments of each person and only says that some are hidden', function () {
    [$paid, $hidden, $never] = Person::factory()->count(3)->create()->all();
    aidStudyFor($paid);
    aidHumanitarianFor($hidden);

    $summaries = app(SavedListAidReader::class)->summaries(
        [$paid->id, $hidden->id, $never->id],
        CaseStudyFormInput::user(['case_studies.view']),
    );

    expect($summaries[$paid->id])->toBe(['count' => 1, 'last_date' => '2026-03-10', 'hidden' => false])
        ->and($summaries[$hidden->id])->toBe(['count' => 0, 'last_date' => null, 'hidden' => true])
        ->and($summaries[$never->id])->toBe(['count' => 0, 'last_date' => null, 'hidden' => false]);
});

it('filters the rows by who received, a hidden payment included', function () {
    [$paid, $hidden, $never] = Person::factory()->count(3)->create()->all();
    aidStudyFor($paid);
    aidHumanitarianFor($hidden);
    $list = aidList([$paid, $hidden, $never]);

    expect(aidPagePeople($list, 'received'))->toBe([$paid->id, $hidden->id])
        ->and(aidPagePeople($list, 'none'))->toBe([$never->id])
        ->and(aidPagePeople($list, null))->toHaveCount(3);
});

it('sends no aid to a user who may not see case studies', function () {
    $person = Person::factory()->create();
    aidStudyFor($person);
    $list = aidList([$person]);

    $props = app(SavedListService::class)->show(
        $list->id,
        ['q' => null, 'status' => null, 'aid' => null, 'per_page' => 50],
        CaseStudyFormInput::user(['persons.view']),
    );

    expect($props['rows']['data'][0]['aid'])->toBeNull()
        ->and($props['can']['aid'])->toBeFalse();
});

it('does not say that a payment led to a person to a user who may not see case studies', function () {
    $name = 'سلوى منير العنابي';
    $person = Person::factory()->create(['full_name' => $name, 'search_name' => ArabicNormalizer::forSearch($name)]);
    $paidAs = 'نادر بسام وليد الطويل';
    CaseStudy::factory()->disbursed()->create([
        'person_id' => $person->id,
        'disbursed_at' => '2026-03-10 09:00:00',
        'person_snapshot' => ['full_name' => $paidAs, 'national_id' => $person->national_id],
    ]);
    $list = aidList([]);
    $row = $list->rows()->create([
        'saved_list_file_id' => $list->files()->value('id'), 'row_number' => 2, 'name' => $paidAs,
        'search_name' => ArabicNormalizer::forSearch($paidAs), 'wait_reason' => SavedListWaitReason::PossibleSame,
    ]);

    $offered = fn (string $permission): array => app(SavedListRowService::class)
        ->candidates($list->id, $row->id, CaseStudyFormInput::user([$permission]))['candidates'];

    expect(array_column($offered('case_studies.view'), 'relation', 'person_id'))->toBe([$person->id => 'اسمه وقت الصرف'])
        ->and(array_column($offered('persons.view'), 'relation', 'person_id'))->toBe([$person->id => null]);
});
