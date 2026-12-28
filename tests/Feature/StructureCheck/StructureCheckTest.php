<?php

use App\Enums\AuditEvent;
use App\Models\Governorate;
use App\Models\Person;
use App\Models\User;
use App\Services\Lookups\LookupMapCache;
use App\Support\ArabicNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CaseStudyFormInput as Form;
use Tests\Support\FakeViteManifest;
use Tests\Support\StorageSnapshot;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    app(LookupMapCache::class)->forgetAll();
});
afterEach(fn () => FakeViteManifest::remove());

/** @param  list<list<string>>  $rows */
function stcFile(array $rows): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'stc');
    $writer = new Writer;
    $writer->openToFile($path);

    foreach ([['الاسم', 'الهوية', 'المحافظة'], ...$rows] as $row) {
        $writer->addRow(Row::fromValues($row));
    }

    $writer->close();

    return new UploadedFile($path, 'list.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

function stcGovernorate(string $name): Governorate
{
    return Governorate::factory()->create(['name' => $name, 'name_normalized' => ArabicNormalizer::forSearch($name)]);
}

function stcPerson(string $name, Governorate $governorate): Person
{
    return Person::factory()->create([
        'full_name' => $name,
        'search_name' => ArabicNormalizer::forSearch($name),
        'governorate_id' => $governorate->id,
    ]);
}

function stcSend(User $user, string $route, UploadedFile $file): TestResponse
{
    return test()->actingAs($user)->withHeader('Accept', 'application/json')
        ->post(route($route), ['file' => $file]);
}

it('shows the page to whoever may see the structure, and never caches it', function () {
    $response = $this->actingAs(Form::user(['persons.view']))->get(route('structure-check.index'));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('structure-check/index')
        ->where('canExport', false));
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('refuses a user without the permission on every route', function (string $method, string $route) {
    $this->actingAs(Form::user(['case_studies.view']))->withHeader('Accept', 'application/json')
        ->{$method}(route($route))->assertForbidden();
})->with([
    ['get', 'structure-check.index'],
    ['post', 'structure-check.check'],
    ['post', 'structure-check.export'],
]);

it('refuses a guest, and the download without the export permission', function () {
    $this->postJson(route('structure-check.check'))->assertUnauthorized();

    stcSend(Form::user(['persons.view']), 'structure-check.export', stcFile([['اسم تجريبي', '', '']]))->assertForbidden();
});

it('reports each row against the structure', function () {
    $mine = stcGovernorate('محافظة الفحص الأولى');
    $other = stcGovernorate('محافظة الفحص الثانية');
    $same = stcPerson('رامي فادي الليموني', $mine);
    $moved = stcPerson('ماهر وسيم البرتقالي', $mine);
    stcPerson('سلوى منير العنابي', $mine);
    stcPerson('سلوى منير العنابي', $mine);

    $response = stcSend(Form::user(['persons.view']), 'structure-check.check', stcFile([
        [$same->full_name, $same->national_id, $mine->name],
        [$moved->full_name, $moved->national_id, $other->name],
        // A trailing row that tells a name only is read as doubtful, so these two say a governorate.
        ['وسيم كنعان الزنبقي', '', $mine->name],
        ['سلوى منير العنابي', '', $mine->name],
        [$same->full_name, $same->national_id, $mine->name],
    ]))->assertOk();

    $response->assertJsonPath('summary.rows', 5)
        ->assertJsonPath('summary.ok', 2)
        ->assertJsonPath('summary.differs', 1)
        ->assertJsonPath('summary.missing', 1)
        ->assertJsonPath('summary.choose', 1)
        ->assertJsonPath('summary.repeated', 2)
        ->assertJsonPath('rows.0.status.value', 'ok')
        ->assertJsonPath('rows.0.id_check.value', 'found')
        ->assertJsonPath('rows.0.name_check.value', 'same')
        ->assertJsonPath('rows.0.repeated', [$response->json('rows.4.row')])
        ->assertJsonPath('rows.1.differing', ['governorate'])
        ->assertJsonPath('rows.2.status.value', 'missing')
        ->assertJsonPath('rows.2.id_check.value', 'missing')
        ->assertJsonPath('field_differences.0.field', 'governorate')
        ->assertJsonPath('field_differences.0.count', 1);

    $governorate = collect($response->json('rows.1.fields'))->firstWhere('field', 'governorate');
    expect($governorate)->toMatchArray(['file' => $other->name, 'registry' => $mine->name, 'state' => 'differs'])
        ->and($response->json('rows.3.candidates'))->toHaveCount(2)
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('writes nothing to the structure or the disk, and audits counts only', function () {
    $person = stcPerson('رامي فادي الليموني', stcGovernorate('محافظة الفحص الأولى'));
    $other = stcGovernorate('محافظة الفحص الثانية');
    $before = [Person::query()->get()->toArray(), StorageSnapshot::files()];

    $response = stcSend(Form::user(['persons.view']), 'structure-check.check', stcFile([
        [$person->full_name, $person->national_id, $other->name],
    ]))->assertOk();

    expect([Person::query()->get()->toArray(), StorageSnapshot::files()])->toBe($before);
    $entries = Activity::query()->where('event', AuditEvent::Checked->value)->get();
    expect($entries)->toHaveCount(1)
        ->and($entries[0]->properties->toArray())->toEqual($response->json('summary'))
        ->and(json_encode($entries[0]->properties, JSON_UNESCAPED_UNICODE))->not->toContain($person->full_name);
});

it('refuses a file that is not a workbook on the file field', function () {
    stcSend(Form::user(['persons.view']), 'structure-check.check', UploadedFile::fake()->createWithContent('list.xlsx', 'not a workbook'))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');
});
