<?php

use App\Models\Person;
use App\Models\SavedList;
use App\Models\SavedListRow;
use App\Services\Lookups\LookupMapCache;
use App\Support\ArabicNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\Support\CaseStudyFormInput as Form;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    app(LookupMapCache::class)->forgetAll();
});
afterEach(fn () => FakeViteManifest::remove());

/** @param  list<list<string>>  $rows */
function slFlowFile(array $rows): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'sl-flow');
    $writer = new Writer;
    $writer->openToFile($path);

    foreach ([['الاسم', 'رقم الهوية', 'التاريخ'], ...$rows] as $row) {
        $writer->addRow(Row::fromValues($row));
    }

    $writer->close();

    return new UploadedFile($path, 'list.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

function slFlowPerson(string $name): Person
{
    return Person::factory()->create(['full_name' => $name, 'search_name' => ArabicNormalizer::forSearch($name)]);
}

function slFlowRow(int $excelRow): SavedListRow
{
    return SavedListRow::query()->where('row_number', $excelRow)->sole();
}

it('takes a list through preview, save, adding, confirmation and removal', function () {
    $known = slFlowPerson('باسم نادر الزيتوني');
    $namesake = slFlowPerson('رامي فادي الليموني');
    slFlowPerson('رامي فادي الليموني');
    $user = Form::user(['persons.view', 'saved_lists.view', 'saved_lists.manage', 'persons.create', 'persons.update', 'persons.delete', 'persons.export']);
    $upload = ['file' => slFlowFile([
        [$known->full_name, (string) $known->national_id, ''],
        ['رامي فادي الليموني', '', ''],
        ['سلوى منير العنابي', '', '2024-05-01'],
        ['ماهر البرتقالي', '', ''],
    ])];

    $preview = $this->actingAs($user)->withHeader('Accept', 'application/json')
        ->post(route('saved-lists.preview'), $upload)
        ->assertOk()
        ->assertJsonPath('summary.ok', 1)
        ->assertJsonPath('summary.missing', 1)
        ->assertJsonPath('summary.choose', 2);
    $this->post(route('saved-lists.store'), [...$upload, 'name' => 'كشف 2026', 'token' => $preview->json('token'), 'file_sha256' => $preview->json('file_sha256')])
        ->assertOk();
    $this->flushHeaders();

    $list = SavedList::query()->sole();
    $back = route('saved-lists.show', $list->id);
    $this->from($back)->post(route('saved-lists.add-missing', $list->id))->assertRedirect($back);
    $added = Person::query()->findOrFail(slFlowRow(4)->person_id);
    $this->get(route('persons.show', $added->id))->assertOk();

    $waiting = ['list' => $list->id, 'row' => slFlowRow(3)->id];
    $candidates = $this->postJson(route('saved-lists.rows.candidates', $waiting))->assertOk();
    expect(array_column($candidates->json('candidates'), 'person_id'))->toContain($namesake->id);
    $this->from($back)->put(route('saved-lists.rows.link', $waiting), ['person_id' => $namesake->id])->assertRedirect($back);
    expect(slFlowRow(3)->person_id)->toBe($namesake->id);
    $this->from($back)->delete(route('saved-lists.rows.unlink', $waiting))->assertRedirect($back);
    expect(slFlowRow(3)->person_id)->toBeNull();

    $short = ['list' => $list->id, 'row' => slFlowRow(5)->id];
    $this->from($back)->post(route('saved-lists.rows.add', $short), ['with_id' => true])->assertSessionHasNoErrors();
    $this->from($back)->patch(route('saved-lists.rows.update', $short), [
        'name' => 'ماهر البرتقالي', 'national_id_text' => null, 'phone_text' => null, 'phone_secondary_text' => null,
        'governorate_text' => null, 'sector_text' => null, 'region_text' => null, 'task_text' => null,
        'gender_text' => null, 'event_date' => '2024-06-02',
    ])->assertSessionHasNoErrors();
    expect(slFlowRow(5)->person_id)->not->toBeNull()
        ->and(slFlowRow(5)->event_date?->format('Y-m-d'))->toBe('2024-06-02');

    $this->get($back)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('counts.rows', 4)->where('counts.choose', 1)->where('counts.ok', 3));
    expect($this->get(route('saved-lists.export', $list->id))->assertOk()->streamedContent())->not->toBeEmpty();

    $this->from($back)->delete(route('saved-lists.rows.destroy', $waiting))->assertRedirect($back);
    $people = Person::query()->count();
    $this->delete(route('saved-lists.destroy', $list->id))->assertRedirect(route('saved-lists.index'));

    expect(SavedList::query()->count())->toBe(0)->and(Person::query()->count())->toBe($people);
    $this->get(route('persons.show', $added->id))->assertOk();
});
