<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\Currency;
use App\Models\CaseStudy;
use App\Models\ExternalCase;
use App\Models\ExternalPerson;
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
use Spatie\Permission\Models\Permission;
use Tests\Support\CaseStudyFormInput as Form;
use Tests\Support\FakeViteManifest;
use Tests\Support\GovernorateTestKit;
use Tests\Support\StorageSnapshot;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    app(LookupMapCache::class)->forgetAll();
});
afterEach(fn () => FakeViteManifest::remove());

const SC_ROUTE_PERMISSIONS = ['case_studies.view', 'persons.view', 'case_studies.export'];

function scRouteUser(array $extra = []): User
{
    return Form::user(['case_studies.view', 'persons.view', ...$extra]);
}

/** @param  list<list<string>>  $rows */
function scRouteFile(array $rows, array $header = ['الاسم']): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'sc-route');
    $writer = new Writer;
    $writer->openToFile($path);

    foreach ([$header, ...$rows] as $row) {
        $writer->addRow(Row::fromValues($row));
    }

    $writer->close();

    return new UploadedFile($path, 'list.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

/** @param  array<string, mixed>  $fields */
function scRouteSend(User $user, string $route, UploadedFile $file, array $fields = []): TestResponse
{
    return test()->actingAs($user)->withHeader('Accept', 'application/json')
        ->post(route($route), ['file' => $file, ...$fields]);
}

function scRoutePerson(string $name, array $attributes = []): Person
{
    return Person::factory()->create(['full_name' => $name, 'search_name' => ArabicNormalizer::forSearch($name), ...$attributes]);
}

function scRoutePaid(Person $person): CaseStudy
{
    return CaseStudy::factory()->disbursed()->create([
        'person_id' => $person->id,
        'amount' => 150,
        'currency' => Currency::Ils,
        'disbursed_at' => '2026-03-10 09:00:00',
        'person_snapshot' => ['full_name' => $person->full_name, 'national_id' => $person->national_id],
    ]);
}

/** Somebody known only from a disbursed humanitarian case. */
function scRouteExternal(string $name): ExternalPerson
{
    $governorate = Governorate::factory()->create(['name' => 'محافظة الفحص المخفية', 'name_normalized' => 'محافظة الفحص المخفية']);
    $person = ExternalPerson::factory()->create([
        'full_name' => $name,
        'search_name' => ArabicNormalizer::forSearch($name),
        'governorate_id' => $governorate->id,
    ]);
    ExternalCase::factory()->disbursed()->create([
        'external_person_id' => $person->id,
        'governorate_id' => $governorate->id,
        'person_snapshot' => ['full_name' => $name, 'national_id' => $person->national_id],
    ]);

    return $person;
}

it('refuses every route of the module without one of its permissions', function (string $method, string $route, string $missing) {
    $user = Form::user(array_values(array_diff(SC_ROUTE_PERMISSIONS, [$missing])));

    $this->actingAs($user)->withHeader('Accept', 'application/json')->{$method}(route($route))->assertForbidden();
})->with([
    'page without case_studies.view' => ['get', 'sheet-check.index', 'case_studies.view'],
    'page without persons.view' => ['get', 'sheet-check.index', 'persons.view'],
    'check without case_studies.view' => ['post', 'sheet-check.check', 'case_studies.view'],
    'check without persons.view' => ['post', 'sheet-check.check', 'persons.view'],
    'download without case_studies.view' => ['post', 'sheet-check.export', 'case_studies.view'],
    'download without persons.view' => ['post', 'sheet-check.export', 'persons.view'],
    'download without case_studies.export' => ['post', 'sheet-check.export', 'case_studies.export'],
]);

it('sends a guest to the login page and answers a guest request with 401', function () {
    $this->get(route('sheet-check.index'))->assertRedirect(route('login'));
    $this->postJson(route('sheet-check.check'))->assertUnauthorized();
    $this->postJson(route('sheet-check.export'))->assertUnauthorized();
});

it('turns a governorate portal account away, whatever it holds', function (string $method, string $route) {
    $account = GovernorateTestKit::account();

    foreach (SC_ROUTE_PERMISSIONS as $permission) {
        Permission::findOrCreate($permission, 'web');
        $account->givePermissionTo($permission);
    }

    $this->actingAs($account)->withHeader('Accept', 'application/json')->{$method}(route($route))->assertForbidden();
})->with([
    'page' => ['get', 'sheet-check.index'],
    'check' => ['post', 'sheet-check.check'],
    'download' => ['post', 'sheet-check.export'],
]);

it('shows the page with the limits and whether the user may download', function () {
    $response = $this->actingAs(scRouteUser())->get(route('sheet-check.index'))->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $response->assertInertia(fn (Assert $page) => $page
        ->component('sheet-check/index')
        ->where('canExport', false)
        ->where('maxBytes', 5120 * 1024)
        ->where('maxRows', 5000));
});

it('answers in exactly the shape the page reads', function () {
    $paid = scRoutePerson('باسم نادر الزيتوني');
    scRoutePaid($paid);
    scRoutePerson('رامي فادي الليموني');
    scRoutePaid(scRoutePerson('رامي فادي الليموني'));

    $response = scRouteSend(scRouteUser(), 'sheet-check.check', scRouteFile([[$paid->full_name], ['رامي فادي الليموني']]))
        ->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(array_keys($response->json()))->toEqualCanonicalizing(['file_sha256', 'sheets', 'sheet', 'other_sheets', 'columns', 'needs_columns', 'summary', 'ignored', 'rows'])
        ->and(array_keys($response->json('columns')))->toEqualCanonicalizing(['header_row', 'list', 'chosen'])
        ->and(array_keys($response->json('columns.chosen')))->toEqualCanonicalizing(['name', 'id', 'governorate', 'amount', 'currency', 'date'])
        ->and(array_keys($response->json('summary')))->toEqualCanonicalizing(['rows', 'people', 'received', 'not_received', 'review', 'not_found', 'duplicates', 'amount_differs', 'date_differs', 'ignored'])
        ->and(array_keys($response->json('rows.0')))->toEqualCanonicalizing([
            'row', 'serial', 'file_name', 'file_id', 'file_amount', 'file_currency', 'file_date', 'status', 'status_label',
            'reason', 'reason_label', 'person', 'matched_by', 'notes', 'receipts', 'candidates', 'more_candidates',
            'choice', 'choice_token', 'duplicate_of', 'duplicate_rows',
        ])
        ->and(array_keys($response->json('rows.0.person')))->toEqualCanonicalizing(['ref', 'source', 'id', 'name', 'national_id', 'governorate'])
        ->and(array_keys($response->json('rows.0.receipts.0')))->toEqualCanonicalizing(['type', 'type_label', 'id', 'number', 'date', 'amount', 'currency'])
        ->and(array_keys($response->json('rows.1.notes.0')))->toEqualCanonicalizing(['key', 'label', 'detail'])
        ->and(array_keys($response->json('rows.1.candidates.0')))->toEqualCanonicalizing(['ref', 'name', 'national_id', 'governorate', 'relation', 'relation_label', 'received', 'count', 'last_date']);

    expect($response->json('file_sha256'))->toMatch('/^[0-9a-f]{64}$/')
        ->and($response->json('rows.0.status'))->toBe('received')
        ->and($response->json('rows.0.person.ref'))->toBe('p:'.$paid->id)
        ->and($response->json('rows.0.person.source'))->toBe('registry')
        ->and($response->json('rows.0.receipts.0.date'))->toBe('10-03-2026')
        ->and($response->json('rows.0.receipts.0.type'))->toBe('study')
        ->and($response->json('rows.1.status'))->toBe('review')
        ->and($response->json('rows.1.candidates.0.received'))->toBeTrue()
        ->and($response->json('rows.1.candidates.0.count'))->toBe(1)
        ->and($response->json('rows.1.candidates.1.last_date'))->toBeNull();
});

it('audits a check once, with counts and no name or ID', function () {
    $paid = scRoutePerson('باسم نادر الزيتوني');
    scRoutePaid($paid);

    $response = scRouteSend(scRouteUser(), 'sheet-check.check', scRouteFile([[$paid->full_name], ['سلوى منير العنابي']]))->assertOk();

    $entries = Activity::query()->where('event', AuditEvent::Checked->value)->get();
    expect($entries)->toHaveCount(1)
        ->and($entries[0]->log_name)->toBe(AuditLogName::CaseStudy->value)
        ->and($entries[0]->properties->toArray())->toEqual($response->json('summary'));

    $stored = json_encode($entries[0]->properties, JSON_UNESCAPED_UNICODE);
    expect($stored)->not->toContain($paid->full_name)->not->toContain($paid->national_id)->not->toContain('العنابي');
});

it('writes no audit entry when no column to look in was chosen', function () {
    scRouteSend(scRouteUser(), 'sheet-check.check', scRouteFile([['باسم نادر الزيتوني']]), ['name_column' => -1, 'id_column' => -1])
        ->assertOk()
        ->assertJsonPath('needs_columns', true)
        ->assertJsonPath('rows', []);

    expect(Activity::query()->where('event', AuditEvent::Checked->value)->count())->toBe(0);
});

it('keeps nothing of the upload', function () {
    $before = StorageSnapshot::files();

    scRouteSend(scRouteUser(), 'sheet-check.check', scRouteFile([['باسم نادر الزيتوني']]))->assertOk();

    expect(StorageSnapshot::files())->toBe($before);
});

it('refuses a file that is not the one the hash names', function (string $route) {
    scRouteSend(scRouteUser(['case_studies.export']), $route, scRouteFile([['باسم نادر الزيتوني']]), ['file_sha256' => str_repeat('0', 64)])
        ->assertUnprocessable()
        ->assertJsonPath('errors.file.0', __('sheet_check.errors.changed'));
})->with(['sheet-check.check', 'sheet-check.export']);

it('wants the file hash with choices and for the download', function (string $route, array $fields) {
    scRouteSend(scRouteUser(['case_studies.export']), $route, scRouteFile([['باسم نادر الزيتوني']]), $fields)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file_sha256');
})->with([
    'choices' => ['sheet-check.check', ['choices' => '{"2":{"ref":"none","token":"0123456789abcdef"}}']],
    'download' => ['sheet-check.export', []],
]);

it('refuses choices it cannot read and does not flash them to the session', function (string $choices) {
    $this->actingAs(scRouteUser())->from(route('sheet-check.index'))
        ->post(route('sheet-check.check'), ['file' => scRouteFile([['باسم نادر الزيتوني']]), 'choices' => $choices, 'file_sha256' => str_repeat('0', 64)])
        ->assertSessionHasErrors('choices');

    expect(session()->getOldInput('choices'))->toBeNull();
})->with([
    'not JSON' => 'x',
    'a ref of another shape' => '{"2":{"ref":"1","token":"0123456789abcdef"}}',
    'no token' => '{"2":{"ref":"p:1"}}',
    'a row that is not a number' => '{"a":{"ref":"p:1","token":"0123456789abcdef"}}',
]);

it('does not apply a choice that does not fit the offered people', function (bool $foreignRef) {
    $other = scRoutePerson('ماهر وسيم البرتقالي');
    scRoutePerson('رامي فادي الليموني');
    $offered = scRoutePerson('رامي فادي الليموني');
    scRoutePaid($offered);
    $user = scRouteUser();
    $file = scRouteFile([['رامي فادي الليموني']]);
    $first = scRouteSend($user, 'sheet-check.check', $file)->assertOk();

    $choice = $foreignRef
        ? ['ref' => 'p:'.$other->id, 'token' => $first->json('rows.0.choice_token')]
        : ['ref' => 'p:'.$offered->id, 'token' => '0123456789abcdef'];
    $second = scRouteSend($user, 'sheet-check.check', $file, ['choices' => json_encode([2 => $choice]), 'file_sha256' => $first->json('file_sha256')])
        ->assertOk()
        ->assertJsonPath('rows.0.status', 'review');

    expect(array_column($second->json('rows.0.notes'), 'key'))->toContain('choice_stale');
})->with(['a foreign person' => true, 'an old token' => false]);

it('sends nothing of a humanitarian record the user may not see', function () {
    $hidden = scRouteExternal('جميل كنان السفرجلي');

    $response = scRouteSend(scRouteUser(), 'sheet-check.check', scRouteFile([[$hidden->full_name]]))
        ->assertOk()
        ->assertJsonPath('rows.0.status', 'review')
        ->assertJsonPath('rows.0.person', null)
        ->assertJsonPath('rows.0.receipts', [])
        ->assertJsonPath('rows.0.candidates', []);

    expect(array_column($response->json('rows.0.notes'), 'key'))->toContain('hidden_record')
        ->and(json_encode($response->json(), JSON_UNESCAPED_UNICODE))
        ->not->toContain($hidden->national_id)
        ->not->toContain('محافظة الفحص المخفية')
        ->not->toContain('"e:');
});

it('shows the humanitarian payment to a user who may see it', function () {
    $external = scRouteExternal('جميل كنان السفرجلي');

    scRouteSend(scRouteUser(['external_cases.view', 'external_cases.all_governorates']), 'sheet-check.check', scRouteFile([[$external->full_name]]))
        ->assertOk()
        ->assertJsonPath('rows.0.status', 'received')
        ->assertJsonPath('rows.0.person.source', 'external')
        ->assertJsonPath('rows.0.person.id', null)
        ->assertJsonPath('rows.0.person.governorate', 'محافظة الفحص المخفية')
        ->assertJsonPath('rows.0.receipts.0.type', 'external');
});
