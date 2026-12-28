<?php

use App\Enums\AuditEvent;
use App\Enums\IdStatus;
use App\Models\CaseStudy;
use App\Models\CaseStudyImport;
use App\Models\Person;
use App\Models\User;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CaseImportWorkbook as Book;
use Tests\Support\CaseStudyFormInput as Form;
use Tests\Support\FakeNationalId;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    app(LookupMapCache::class)->forgetAll();
});
afterEach(function () {
    FakeViteManifest::remove();
    Book::cleanup();
});

const IC_WRONG_PLACE = 'محافظة غير موجودة';

function icUser(): User
{
    return Form::user(['case_studies.import', 'case_studies.view', 'persons.create', 'persons.update']);
}

/** @param  list<array<string, mixed>>  $people  rows by column key */
function icFile(array $people): UploadedFile
{
    return Book::upload(array_map(fn (array $values): array => Book::row($values), $people));
}

/** @param  array<int, array<string, string|null>>  $corrections */
function icCheck(User $user, UploadedFile $file, array $corrections = []): TestResponse
{
    return test()->actingAs($user)->withHeader('Accept', 'application/json')
        ->post(route('case-studies.import.preview'), Book::checkFields($file, corrections: $corrections));
}

/**
 * @param  array<int, array<string, string|null>>  $corrections  what the check was made with, which the token covers
 * @param  array<int, array<string, string|null>>|null  $sent  what the save really carries, when it is not the same
 */
function icSave(User $user, UploadedFile $file, array $corrections = [], ?array $sent = null): TestResponse
{
    $fields = Book::storeFields($file, corrections: $corrections);
    $sent === null || $fields['corrections'] = json_encode($sent, JSON_UNESCAPED_UNICODE);

    return test()->actingAs($user)->post(route('case-studies.import.store'), $fields);
}

it('hands the error the cell it is about, so the page can offer it for a fix', function () {
    $file = icFile([Book::newPerson(), Book::newPerson(['governorate' => IC_WRONG_PLACE])]);

    $errors = collect(icCheck(icUser(), $file)->assertOk()->assertJsonPath('ok', false)->json('errors'));

    expect($errors)->toHaveCount(1)
        ->and($errors->first()['row'])->toBe(3)
        ->and($errors->first()['key'])->toBe('governorate')
        ->and($errors->first()['value'])->toBe(IC_WRONG_PLACE);
});

it('previews a wrong cell as fine once the correction is laid over it, and echoes the correction', function () {
    $file = icFile([Book::newPerson(), Book::newPerson(['governorate' => IC_WRONG_PLACE])]);
    $fix = [3 => ['governorate' => Book::GOVERNORATE]];

    $json = icCheck(icUser(), $file, $fix)->assertOk()->assertJsonPath('ok', true)->json();

    expect($json['errors'])->toBe([])
        ->and($json['corrected'])->toBe([['row' => 3, 'key' => 'governorate', 'column' => 'المحافظة', 'value' => Book::GOVERNORATE]]);
});

it('saves the corrected value and not the one in the file, which stays untouched', function () {
    $id = FakeNationalId::withChecksum();
    $file = icFile([Book::newPerson(), Book::newPerson(['national_id' => $id, 'governorate' => IC_WRONG_PLACE])]);
    $bytes = file_get_contents($file->getRealPath());
    $fix = [3 => ['governorate' => Book::GOVERNORATE]];

    icSave(icUser(), $file, $fix)->assertSessionHasNoErrors();

    expect(Person::query()->where('national_id', $id)->value('governorate_id'))->toBe(Book::governorate()->id)
        ->and(CaseStudy::query()->count())->toBe(2)
        ->and(file_get_contents($file->getRealPath()))->toBe($bytes);
});

it('keeps blocking the save while any error is left, corrected or not', function () {
    $file = icFile([Book::newPerson(['governorate' => IC_WRONG_PLACE]), Book::newPerson(['gender' => 'غير معروف'])]);

    icSave(icUser(), $file, [2 => ['governorate' => Book::GOVERNORATE]])->assertSessionHasErrors('file');
    icSave(icUser(), $file)->assertSessionHasErrors('file');

    expect(CaseStudy::query()->count())->toBe(0)
        ->and(Person::query()->count())->toBe(0);
});

it('refuses a save whose corrections are not the ones the check was made with', function () {
    $file = icFile([Book::newPerson(['governorate' => IC_WRONG_PLACE])]);
    $checked = [2 => ['governorate' => Book::GOVERNORATE]];

    icSave(icUser(), $file, $checked, [2 => ['governorate' => Book::GOVERNORATE, 'full_name' => 'اسم آخر لم يُفحص']])
        ->assertSessionHasErrors(['file' => __('case_study_import.errors.mode_mismatch')]);
    icSave(icUser(), $file, $checked, [])->assertSessionHasErrors(['file' => __('case_study_import.errors.mode_mismatch')]);

    expect(Person::query()->count())->toBe(0)
        ->and(CaseStudyImport::query()->count())->toBe(0);
});

it('refuses a correction for a row the file does not have', function () {
    $file = icFile([Book::newPerson()]);

    icCheck(icUser(), $file, [7 => ['full_name' => 'اسم']])->assertOk()->assertJsonPath('ok', false)
        ->assertJsonPath('file_errors.0', __('case_study_import.errors.correction_outside_file'));
    icSave(icUser(), $file, [7 => ['full_name' => 'اسم']])->assertInvalid(['file']);

    expect(Person::query()->count())->toBe(0);
});

it('refuses a correction for a column the header of the file does not have', function () {
    $header = array_values(array_diff(Book::headers(), ['رقم الجوال']));
    $row = array_values(array_diff_key(Book::row(Book::newPerson()), [2 => true]));
    $file = Book::upload([$row], $header);

    icCheck(icUser(), $file)->assertOk()->assertJsonPath('ok', true);
    icCheck(icUser(), $file, [2 => ['phone_primary' => '0590000000']])->assertOk()->assertJsonPath('ok', false) // @fake-pii
        ->assertJsonPath('file_errors.0', __('case_study_import.errors.correction_outside_file'));
});

it('gives an error about a column the file lacks no cell to fix', function () {
    $header = array_values(array_diff(Book::headers(), ['الحالة الاجتماعية']));
    $row = array_values(array_diff_key(Book::row(Book::newPerson()), [9 => true]));

    $errors = collect(icCheck(icUser(), Book::upload([$row], $header))->assertOk()->json('errors'));

    $about = $errors->where('column', 'الحالة الاجتماعية');

    expect($about)->not->toBeEmpty()
        ->and($about->every(fn (array $error): bool => $error['key'] === null))->toBeTrue();
});

it('rejects corrections that name a key, a row or a text the import cannot have', function (array $corrections) {
    $file = icFile([Book::newPerson()]);

    icCheck(icUser(), $file, $corrections)->assertUnprocessable()->assertJsonValidationErrors('corrections');
})->with([
    'a column outside the template' => [[2 => ['sector' => 'قاطع']]],
    'a made-up column' => [[2 => ['not_a_column' => 'x']]],
    'the header row' => [[1 => ['full_name' => 'اسم']]],
    'a row past the reader limit' => [[2001 => ['full_name' => 'اسم']]],
    'a row that is not a number' => [['abc' => ['full_name' => 'اسم']]],
    'cells that are not a list of columns' => [[2 => 'نص']],
    'a text over the limit' => [[2 => ['full_name' => str_repeat('ا', 5001)]]],
    'a text that is a list' => [[2 => ['full_name' => ['a', 'b']]]],
]);

it('rejects more corrected rows than a file can have', function () {
    $corrections = [];
    foreach (range(2, 502) as $row) {
        $corrections[$row] = ['full_name' => 'اسم'];
    }

    icCheck(icUser(), icFile([Book::newPerson()]), $corrections)->assertUnprocessable()->assertJsonValidationErrors('corrections');
});

it('records how many cells and rows were corrected and no cell value', function () {
    $id = FakeNationalId::withChecksum();
    $file = icFile([
        Book::newPerson(['national_id' => $id, 'governorate' => IC_WRONG_PLACE, 'gender' => 'غير معروف']),
        Book::newPerson(['full_name' => 'اسم خاطئ بالملف']),
    ]);
    $fix = [2 => ['governorate' => Book::GOVERNORATE, 'gender' => 'أنثى'], 3 => ['full_name' => 'اسم مصحح لا يجب أن يظهر']];

    icSave(icUser(), $file, $fix)->assertSessionHasNoErrors();

    $entry = Activity::query()->where('event', AuditEvent::Imported->value)->sole();
    $text = json_encode([$entry->description, $entry->properties->toArray()], JSON_UNESCAPED_UNICODE);

    expect($entry->properties['corrected_cells'])->toBe(3)
        ->and($entry->properties['corrected_rows'])->toBe(2)
        ->and($text)->not->toContain($id)->not->toContain('اسم مصحح')->not->toContain(Book::GOVERNORATE);
});

it('records no corrections for a file saved as it was', function () {
    icSave(icUser(), icFile([Book::newPerson()]))->assertSessionHasNoErrors();

    $entry = Activity::query()->where('event', AuditEvent::Imported->value)->sole();

    expect($entry->properties['corrected_cells'])->toBe(0)
        ->and($entry->properties['corrected_rows'])->toBe(0);
});

it('keeps the import closed to a user without the permission, corrections or not', function () {
    $file = icFile([Book::newPerson()]);
    $user = Form::user(['case_studies.view']);

    icCheck($user, $file, [2 => ['full_name' => 'اسم']])->assertForbidden();
    icSave($user, $file, [2 => ['full_name' => 'اسم']])->assertForbidden();
});

it('offers the page the values each list column accepts', function () {
    Book::governorate();

    $this->actingAs(icUser())->get(route('case-studies.import.create'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('allowed.governorate', fn ($list): bool => collect($list)->contains(Book::GOVERNORATE))
            ->where('allowed.gender', ['ذكر', 'أنثى'])
            ->has('allowed.disbursement_source')->has('allowed.committee')->has('allowed.marital_status')->has('allowed.currency')
            ->missing('allowed.housing_type'));
});

it('does not flash the corrections, which hold names and ids, into the session of a failed save', function () {
    $file = icFile([Book::newPerson(['governorate' => IC_WRONG_PLACE])]);

    icSave(icUser(), $file, [2 => ['full_name' => 'اسم لا يجب أن يبقى في الجلسة']])->assertSessionHasErrors('file');

    expect(session()->getOldInput())->toHaveKey('import_type')
        ->and(session()->getOldInput())->not->toHaveKey('corrections');
});

it('reads the corrections from the one JSON field the page sends', function () {
    $file = icFile([Book::newPerson(['governorate' => IC_WRONG_PLACE])]);
    $fields = Book::checkFields($file);

    $fields['corrections'] = json_encode([2 => ['governorate' => Book::GOVERNORATE]], JSON_UNESCAPED_UNICODE);
    test()->actingAs(icUser())->withHeader('Accept', 'application/json')->post(route('case-studies.import.preview'), $fields)
        ->assertOk()->assertJsonPath('ok', true);

    $fields['corrections'] = ['2' => ['governorate' => Book::GOVERNORATE]];
    test()->actingAs(icUser())->withHeader('Accept', 'application/json')->post(route('case-studies.import.preview'), $fields)
        ->assertUnprocessable()->assertJsonValidationErrors('corrections');
});

it('refuses corrections that are not valid JSON, are too long or are not UTF-8', function (string $sent) {
    $fields = [...Book::checkFields(icFile([Book::newPerson()])), 'corrections' => $sent];

    test()->actingAs(icUser())->withHeader('Accept', 'application/json')->post(route('case-studies.import.preview'), $fields)
        ->assertUnprocessable()->assertJsonValidationErrors('corrections');
})->with([
    'text that is not JSON' => ['{2: nope'],
    'JSON that is a number' => ['5'],
    'a byte that is not UTF-8' => ["{\"2\":{\"full_name\":\"\xB1\"}}"],
    'more than the limit' => [str_repeat('a', 1_000_001)],
]);

it('receives every cell of a large correction next to the row choices', function () {
    $corrections = [];
    foreach (range(2, 501) as $row) {
        $corrections[$row] = ['full_name' => 'اسم', 'governorate' => Book::GOVERNORATE];
    }
    $fields = [...Book::checkFields(icFile([Book::newPerson()]), corrections: $corrections), 'choices' => array_fill_keys(range(2, 501), 'file')];

    // Row 2 exists; the others lie outside the file, which the check reports only if it received them.
    test()->actingAs(icUser())->withHeader('Accept', 'application/json')->post(route('case-studies.import.preview'), $fields)
        ->assertOk()->assertJsonPath('file_errors.0', __('case_study_import.errors.correction_outside_file'));
});

it('adds a new person whose id the user confirmed, and finds them by it the next time', function () {
    $user = icUser();
    $id = FakeNationalId::withChecksum(false);
    $file = icFile([Book::newPerson(['national_id' => $id]), Book::newPerson()]);
    $confirmed = [2 => ['id_confirmed' => $id]];

    icCheck($user, $file)->assertOk()->assertJsonPath('ok', false);
    icCheck($user, $file, $confirmed)->assertOk()->assertJsonPath('ok', true)->assertJsonPath('corrected', []);
    icSave($user, $file, $confirmed)->assertSessionHasNoErrors();

    $person = Person::query()->where('national_id', $id)->sole();
    expect($person->id_status)->toBe(IdStatus::InvalidChecksum)
        ->and(CaseStudy::query()->count())->toBe(2);

    $again = collect(icCheck($user, icFile([Book::newPerson(['national_id' => $id])]))->assertOk()->json('errors'));
    expect($again->pluck('column')->all())->toBe([null]);
});

it('finds a person added by hand with that id instead of adding a second one', function () {
    $user = icUser();
    $id = FakeNationalId::withChecksum(false);
    $file = icFile([Book::newPerson(['national_id' => $id])]);
    $byHand = Person::factory()->create(['national_id' => null, 'national_id_raw' => $id, 'id_status' => IdStatus::InvalidChecksum->value, 'full_name' => 'اسم تجريبي للاستيراد', 'gender' => 'male', 'marital_status' => 'married', 'governorate_id' => Book::governorate()->id]);

    icCheck($user, $file)->assertOk()->assertJsonPath('ok', true);
    icSave($user, $file)->assertSessionHasNoErrors();

    expect(Person::query()->count())->toBe(1)
        ->and(CaseStudy::query()->sole()->person_id)->toBe($byHand->id);

    $again = collect(icCheck($user, $file, [2 => ['id_confirmed' => $id]])->assertOk()->assertJsonPath('ok', false)->json('errors'));
    expect($again->pluck('column')->all())->toBe([null]);
});

it('refuses an id that several people were added with by hand', function () {
    $id = FakeNationalId::withChecksum(false);
    Person::factory()->count(2)->create(['national_id' => null, 'national_id_raw' => $id, 'id_status' => IdStatus::InvalidChecksum->value]);

    $errors = collect(icCheck(icUser(), icFile([Book::newPerson(['national_id' => $id])]), [2 => ['id_confirmed' => $id]])->assertOk()->json('errors'));

    expect($errors->pluck('message'))->toContain(__('case_study_import.errors.shared_id'));
});

it('does not take a confirmation given for another id, or for a number that is not an id', function () {
    $user = icUser();
    $file = icFile([Book::newPerson(['national_id' => FakeNationalId::withChecksum(false)])]);
    $short = icFile([Book::newPerson(['national_id' => '1234'])]);

    icCheck($user, $file, [2 => ['id_confirmed' => FakeNationalId::withChecksum(false)]])->assertOk()->assertJsonPath('ok', false);
    icCheck($user, $short, [2 => ['id_confirmed' => '1234']])->assertOk()->assertJsonPath('ok', false);
});
