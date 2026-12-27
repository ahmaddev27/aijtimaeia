<?php

use App\Models\Person;
use App\Models\SavedList;
use App\Models\SavedListRow;
use App\Models\User;
use App\Services\Lookups\LookupMapCache;
use App\Support\ArabicNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Spatie\Permission\Models\Permission;
use Tests\Support\CaseStudyFormInput as Form;
use Tests\Support\FakeViteManifest;
use Tests\Support\GovernorateTestKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    app(LookupMapCache::class)->forgetAll();
});
afterEach(fn () => FakeViteManifest::remove());

const SL_HTTP_READ = ['persons.view', 'saved_lists.view'];

const SL_HTTP_MANAGE = [...SL_HTTP_READ, 'saved_lists.manage', 'persons.create', 'persons.update'];

const SL_HTTP_DELETE = [...SL_HTTP_READ, 'saved_lists.manage', 'persons.delete'];

const SL_HTTP_EXPORT = [...SL_HTTP_READ, 'persons.export'];

function slHttpUser(array $permissions = SL_HTTP_MANAGE): User
{
    return Form::user($permissions);
}

/** @param  list<string>  $names */
function slHttpFile(array $names): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'sl-http');
    $writer = new Writer;
    $writer->openToFile($path);

    foreach (['الاسم', ...$names] as $name) {
        $writer->addRow(Row::fromValues([$name]));
    }

    $writer->close();

    return new UploadedFile($path, 'list.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

/** @param  array<string, mixed>  $fields */
function slHttpSend(User $user, string $route, UploadedFile $file, array $fields = []): TestResponse
{
    return test()->actingAs($user)->withHeader('Accept', 'application/json')
        ->post(route($route), ['file' => $file, ...$fields]);
}

/**
 * Looks at the file, then saves what was seen.
 *
 * @param  array<string, mixed>  $fields
 */
function slHttpSave(User $user, UploadedFile $file, array $fields = []): TestResponse
{
    $preview = slHttpSend($user, 'saved-lists.preview', $file)->assertOk();

    return slHttpSend($user, 'saved-lists.store', $file, [
        'name' => 'كشف التجربة',
        'token' => $preview->json('token'),
        'file_sha256' => $preview->json('file_sha256'),
        ...$fields,
    ]);
}

function slHttpPerson(string $name): Person
{
    return Person::factory()->create(['full_name' => $name, 'search_name' => ArabicNormalizer::forSearch($name)]);
}

/** What the page sends for a row: every text, and the date. */
const SL_HTTP_ROW = [
    'name' => 'رامي فادي الليموني', 'national_id_text' => null, 'phone_text' => null, 'phone_secondary_text' => null,
    'governorate_text' => null, 'sector_text' => null, 'region_text' => null, 'task_text' => null, 'gender_text' => null,
];

/** A saved list with one row that waits because two people of the registry have its name. */
function slHttpWaiting(User $user): SavedListRow
{
    slHttpPerson('رامي فادي الليموني');
    slHttpPerson('رامي فادي الليموني');
    slHttpSave($user, slHttpFile(['رامي فادي الليموني']))->assertOk();

    return SavedListRow::query()->sole();
}

/** @return array{list: int, row: int} */
function slHttpIds(SavedListRow $row): array
{
    return ['list' => $row->saved_list_id, 'row' => $row->id];
}

dataset('saved list routes', [
    'index' => ['get', 'saved-lists.index', [], SL_HTTP_READ],
    'create' => ['get', 'saved-lists.create', [], SL_HTTP_MANAGE],
    'preview' => ['post', 'saved-lists.preview', [], SL_HTTP_MANAGE],
    'store' => ['post', 'saved-lists.store', [], SL_HTTP_MANAGE],
    'show' => ['get', 'saved-lists.show', ['list' => 999999], SL_HTTP_READ],
    'update' => ['patch', 'saved-lists.update', ['list' => 999999], SL_HTTP_MANAGE],
    'destroy' => ['delete', 'saved-lists.destroy', ['list' => 999999], SL_HTTP_DELETE],
    'export' => ['get', 'saved-lists.export', ['list' => 999999], SL_HTTP_EXPORT],
    'candidates' => ['post', 'saved-lists.rows.candidates', ['list' => 999999, 'row' => 999999], SL_HTTP_MANAGE],
    'search' => ['post', 'saved-lists.rows.search', ['list' => 999999, 'row' => 999999], SL_HTTP_MANAGE],
    'link' => ['put', 'saved-lists.rows.link', ['list' => 999999, 'row' => 999999], SL_HTTP_MANAGE],
    'add' => ['post', 'saved-lists.rows.add', ['list' => 999999, 'row' => 999999], SL_HTTP_MANAGE],
    'unlink' => ['delete', 'saved-lists.rows.unlink', ['list' => 999999, 'row' => 999999], SL_HTTP_MANAGE],
    'row correction' => ['patch', 'saved-lists.rows.update', ['list' => 999999, 'row' => 999999], SL_HTTP_MANAGE],
    'row removal' => ['delete', 'saved-lists.rows.destroy', ['list' => 999999, 'row' => 999999], SL_HTTP_MANAGE],
    'add missing' => ['post', 'saved-lists.add-missing', ['list' => 999999], SL_HTTP_MANAGE],
    'settle all' => ['post', 'saved-lists.settle-all', ['list' => 999999], SL_HTTP_MANAGE],
    'differences' => ['post', 'saved-lists.rows.differences', ['list' => 999999, 'row' => 999999], SL_HTTP_MANAGE],
    'settle' => ['put', 'saved-lists.rows.differences.settle', ['list' => 999999, 'row' => 999999], SL_HTTP_MANAGE],
]);

it('refuses a user who lacks any one permission of the route', function (string $method, string $route, array $params, array $needed) {
    foreach ($needed as $missing) {
        $user = slHttpUser(array_values(array_diff($needed, [$missing])));

        $this->actingAs($user)->withHeader('Accept', 'application/json')->{$method}(route($route, $params))->assertForbidden();
    }
})->with('saved list routes');

it('answers a guest with 401 and a governorate account with 403', function (string $method, string $route, array $params, array $needed) {
    $this->withHeader('Accept', 'application/json')->{$method}(route($route, $params))->assertUnauthorized();

    $account = GovernorateTestKit::account();
    foreach ($needed as $permission) {
        Permission::findOrCreate($permission, 'web');
        $account->givePermissionTo($permission);
    }

    $this->actingAs($account)->withHeader('Accept', 'application/json')->{$method}(route($route, $params))->assertForbidden();
})->with('saved list routes');

it('answers 404 for a list or a row that is not there', function (string $method, string $route, array $params, array $fields) {
    $user = slHttpUser([...SL_HTTP_MANAGE, 'persons.delete', 'persons.export']);

    $this->actingAs($user)->withHeader('Accept', 'application/json')->{$method}(route($route, $params), $fields)->assertNotFound();
})->with([
    'show' => ['get', 'saved-lists.show', ['list' => 999999], []],
    'rename' => ['patch', 'saved-lists.update', ['list' => 999999], ['name' => 'اسم']],
    'delete' => ['delete', 'saved-lists.destroy', ['list' => 999999], []],
    'export' => ['get', 'saved-lists.export', ['list' => 999999], []],
    'unlink' => ['delete', 'saved-lists.rows.unlink', ['list' => 999999, 'row' => 999999], []],
    'row removal' => ['delete', 'saved-lists.rows.destroy', ['list' => 999999, 'row' => 999999], []],
    'an id that is no number' => ['get', 'saved-lists.show', ['list' => 'abc'], []],
]);

it('shows the lists and the create page without caching them', function () {
    $index = $this->actingAs(slHttpUser(SL_HTTP_READ))->get(route('saved-lists.index'))->assertOk();
    expect($index->headers->get('Cache-Control'))->toContain('no-store');
    $index->assertInertia(fn (Assert $page) => $page->component('saved-lists/index')->where('canManage', false)->has('lists.data', 0));

    $create = $this->actingAs(slHttpUser())->get(route('saved-lists.create'))->assertOk();
    expect($create->headers->get('Cache-Control'))->toContain('no-store');
    $create->assertInertia(fn (Assert $page) => $page
        ->component('saved-lists/create')
        ->where('maxBytes', 5120 * 1024)
        ->where('maxRows', 5000)
        ->missing('kinds'));
});

it('previews in the shape the page reads and writes nothing', function () {
    $response = slHttpSend(slHttpUser(), 'saved-lists.preview', slHttpFile(['سلوى منير العنابي']))->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(array_keys($response->json()))->toEqualCanonicalizing(['file_sha256', 'token', 'sheets', 'sheet', 'other_sheets', 'columns', 'needs_columns', 'summary', 'samples', 'ignored', 'unread', 'saved_in'])
        ->and(array_keys($response->json('summary')))->toEqualCanonicalizing(['rows', 'ok', 'differs', 'missing', 'choose', 'ignored', 'unread_dates', 'cut'])
        ->and(array_keys($response->json('samples')))->toEqualCanonicalizing(['ok', 'differs', 'missing', 'choose'])
        ->and(array_keys($response->json('columns.chosen')))->toContain('name', 'id', 'governorate', 'phone', 'task', 'date')
        ->and($response->json('summary.missing'))->toBe(1)
        ->and(SavedList::query()->count())->toBe(0)
        ->and(Person::query()->count())->toBe(0);
});

it('saves a list, answers where it is and flashes that it did', function () {
    $response = slHttpSave(slHttpUser(), slHttpFile(['سلوى منير العنابي']))->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->json('redirect'))->toBe(route('saved-lists.show', SavedList::query()->sole()->id))
        ->and(session('status'))->toBe(__('saved_lists.status.saved'));
});

it('shows one list with its counts, filters, rows and what the user may do', function () {
    $user = slHttpUser();
    $row = slHttpWaiting($user);

    $response = $this->actingAs($user)->get(route('saved-lists.show', ['list' => $row->saved_list_id, 'aid' => 'none']))->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $response->assertInertia(fn (Assert $page) => $page
        ->component('saved-lists/show')
        ->where('list.name', 'كشف التجربة')
        ->where('counts.rows', 1)
        ->where('counts.choose', 1)
        // Without case_studies.view the aid filter is not applied and no aid is told.
        ->where('filters.aid', null)
        ->where('filters.per_page', 50)
        ->where('can.aid', false)
        ->where('rows.data.0.wait.value', 'namesake')
        ->where('rows.data.0.status', 'choose')
        ->where('rows.data.0.diff', [])
        ->where('rows.data.0.aid', null));
});

it('answers the candidates and the search of a row as JSON', function () {
    $user = slHttpUser();
    $ids = slHttpIds(slHttpWaiting($user));

    $candidates = $this->actingAs($user)->postJson(route('saved-lists.rows.candidates', $ids))->assertOk();
    $search = $this->actingAs($user)->postJson(route('saved-lists.rows.search', $ids), ['q' => 'رامي'])->assertOk();

    expect($candidates->headers->get('Cache-Control'))->toContain('no-store')
        ->and(array_keys($candidates->json()))->toEqualCanonicalizing(['candidates', 'outside', 'more', 'add'])
        ->and(array_keys($candidates->json('add')))->toEqualCanonicalizing(['with_id', 'without_id', 'holder', 'blocked'])
        ->and($search->headers->get('Cache-Control'))->toContain('no-store')
        ->and(array_keys($search->json()))->toEqualCanonicalizing(['results', 'hint']);
});

it('tells what differs on a row, settles it and answers in the shape the page reads', function () {
    $user = slHttpUser();
    $row = slHttpWaiting($user);
    $person = Person::query()->orderBy('id')->firstOrFail();
    $row->update(['person_id' => $person->id, 'link_source' => 'user', 'wait_reason' => null, 'phone_text' => '0590000001']); // @fake-pii
    $ids = slHttpIds($row);

    $found = $this->actingAs($user)->postJson(route('saved-lists.rows.differences', $ids))->assertOk();
    expect($found->headers->get('Cache-Control'))->toContain('no-store')
        ->and(array_keys($found->json('fields.0')))->toEqualCanonicalizing(['field', 'label', 'file', 'structure', 'can_apply', 'why_not']);

    $this->actingAs($user)->from(route('saved-lists.show', $row->saved_list_id))
        ->put(route('saved-lists.rows.differences.settle', $ids), ['apply' => []])
        ->assertRedirect(route('saved-lists.show', $row->saved_list_id))
        ->assertSessionHas('status', __('saved_lists.status.kept'));
});

it('adds the missing and settles the rest of a list from its page', function () {
    $user = slHttpUser();
    slHttpSave($user, slHttpFile(['سلوى منير العنابي']))->assertOk();
    $list = SavedList::query()->sole();
    $back = route('saved-lists.show', $list->id);

    $this->actingAs($user)->from($back)->post(route('saved-lists.add-missing', $list->id))
        ->assertRedirect($back)
        ->assertSessionHas('status', __('saved_lists.status.added_missing', ['added' => 1, 'linked' => 0, 'left' => 0]));
    $this->actingAs($user)->from($back)->post(route('saved-lists.settle-all', $list->id), ['mode' => 'keep'])
        ->assertRedirect($back)
        ->assertSessionHas('status', __('saved_lists.status.kept_all', ['count' => 0]));

    expect(Person::query()->count())->toBe(1);
});

it('renames and deletes a list and leaves the people', function () {
    $user = slHttpUser([...SL_HTTP_MANAGE, 'persons.delete']);
    slHttpPerson('سلوى منير العنابي');
    slHttpSave($user, slHttpFile(['سلوى منير العنابي']))->assertOk();
    $list = SavedList::query()->sole();

    $this->actingAs($user)->from(route('saved-lists.show', $list->id))
        ->patch(route('saved-lists.update', $list->id), ['name' => 'اسم آخر'])
        ->assertRedirect(route('saved-lists.show', $list->id))
        ->assertSessionHas('status', __('saved_lists.status.renamed'));
    expect($list->refresh()->name)->toBe('اسم آخر');

    $this->actingAs($user)->delete(route('saved-lists.destroy', $list->id))
        ->assertRedirect(route('saved-lists.index'))
        ->assertSessionHas('status', __('saved_lists.status.deleted'));
    expect(SavedList::query()->count())->toBe(0)
        ->and(SavedListRow::query()->count())->toBe(0)
        ->and(Person::query()->count())->toBe(1);
});

it('refuses a save that is not what the user saw', function (array $fields, string $field, string $message) {
    slHttpSave(slHttpUser(), slHttpFile(['سلوى منير العنابي']), $fields)
        ->assertUnprocessable()
        ->assertJsonPath("errors.$field.0", __($message));

    expect(SavedList::query()->count())->toBe(0)->and(Person::query()->count())->toBe(0);
})->with([
    'another result' => [['token' => str_repeat('0', 64)], 'token', 'saved_lists.errors.stale'],
    'no name' => [['name' => ''], 'name', 'saved_lists.errors.name_invalid'],
]);

it('refuses a file that is not the one the hash names', function () {
    slHttpSave(slHttpUser(), slHttpFile(['سلوى منير العنابي']), ['file_sha256' => str_repeat('0', 64)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');
});

it('refuses a name that is taken', function () {
    $user = slHttpUser();
    slHttpSave($user, slHttpFile(['سلوى منير العنابي']))->assertOk();

    slHttpSave($user, slHttpFile(['ماهر وسيم البرتقالي']))
        ->assertUnprocessable()
        ->assertJsonPath('errors.name.0', __('saved_lists.errors.name_taken'));
});

it('refuses a worksheet that is already saved and names its list', function () {
    $user = slHttpUser();
    $file = slHttpFile(['سلوى منير العنابي']);
    slHttpSave($user, $file)->assertOk();

    slHttpSave($user, $file, ['name' => 'كشف آخر'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.file.0', __('saved_lists.errors.already_saved', ['name' => 'كشف التجربة']));
});

it('refuses to save or to add while another save runs', function () {
    $user = slHttpUser();
    $ids = slHttpIds(slHttpWaiting($user));
    expect(Cache::lock('saved-lists:write', 660)->get())->toBeTrue();

    slHttpSave($user, slHttpFile(['ماهر وسيم البرتقالي']), ['name' => 'كشف آخر'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.save.0', __('saved_lists.errors.busy'));
    $this->actingAs($user)->postJson(route('saved-lists.rows.add', $ids), ['with_id' => true])
        ->assertUnprocessable()
        ->assertJsonPath('errors.row.0', __('saved_lists.errors.busy'));
});

it('refuses to tie a row to a deleted person', function () {
    $user = slHttpUser();
    $row = slHttpWaiting($user);
    $deleted = tap(slHttpPerson('ماهر وسيم البرتقالي'))->delete();

    $this->actingAs($user)->putJson(route('saved-lists.rows.link', slHttpIds($row)), ['person_id' => $deleted->id])
        ->assertUnprocessable()
        ->assertJsonPath('errors.person_id.0', __('saved_lists.errors.person_gone'));

    expect($row->refresh()->person_id)->toBeNull();
});

it('validates what it is sent', function (string $method, string $route, array $fields, string $field) {
    $user = slHttpUser();
    $ids = slHttpIds(slHttpWaiting($user));

    $this->actingAs($user)->{$method.'Json'}(route($route, $ids), $fields)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'link without a person' => ['put', 'saved-lists.rows.link', [], 'person_id'],
    'add without saying whether with the ID' => ['post', 'saved-lists.rows.add', [], 'with_id'],
    'search without a term' => ['post', 'saved-lists.rows.search', [], 'q'],
    'a text left out' => ['patch', 'saved-lists.rows.update', ['event_date' => null], 'name'],
    'a date left out' => ['patch', 'saved-lists.rows.update', SL_HTTP_ROW, 'event_date'],
    'a date before 1948' => ['patch', 'saved-lists.rows.update', [...SL_HTTP_ROW, 'event_date' => '1947-12-31'], 'event_date'],
    'a date in the future' => ['patch', 'saved-lists.rows.update', [...SL_HTTP_ROW, 'event_date' => '2999-01-01'], 'event_date'],
    'a date of another shape' => ['patch', 'saved-lists.rows.update', [...SL_HTTP_ROW, 'event_date' => '01-05-2024'], 'event_date'],
    'a field that is not one' => ['put', 'saved-lists.rows.differences.settle', ['apply' => ['source']], 'apply.0'],
]);

it('asks for a whole date in plain words and keeps the stored one', function (string $typed) {
    $user = slHttpUser();
    $row = slHttpWaiting($user);
    $row->update(['event_date' => '2024-03-05']);

    $this->actingAs($user)->patchJson(route('saved-lists.rows.update', slHttpIds($row)), [...SL_HTTP_ROW, 'event_date' => $typed])
        ->assertUnprocessable()
        ->assertJsonPath('errors.event_date.0', __('saved_lists.errors.event_date_format'));

    expect($row->refresh()->event_date?->format('Y-m-d'))->toBe('2024-03-05');
})->with(['a year alone' => '2024', 'a day that does not exist' => '2024-02-31']);

it('refuses an upload without a file', function (string $route) {
    $this->actingAs(slHttpUser())->postJson(route($route))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file'])
        ->assertJsonPath('errors.file.0', __('sheet_check.errors.file_required'));
})->with(['saved-lists.preview', 'saved-lists.store']);

it('limits the previews of one user to 20 a minute, in JSON', function () {
    $user = slHttpUser();

    foreach (range(1, 20) as $ignored) {
        $this->actingAs($user)->postJson(route('saved-lists.preview'))->assertUnprocessable();
    }

    $this->actingAs($user)->postJson(route('saved-lists.preview'))
        ->assertStatus(429)
        ->assertJsonPath('message', __('saved_lists.errors.throttled'));
});
