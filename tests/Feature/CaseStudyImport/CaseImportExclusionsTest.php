<?php

use App\Enums\AuditEvent;
use App\Models\CaseStudy;
use App\Models\CaseStudyImport;
use App\Models\Person;
use App\Models\User;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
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

const EX_WRONG_PLACE = 'محافظة غير موجودة';

function exUser(): User
{
    return Form::user(['case_studies.import', 'case_studies.view', 'persons.create', 'persons.update']);
}

/** @param  list<array<string, mixed>>  $people  rows by column key */
function exFile(array $people): UploadedFile
{
    return Book::upload(array_map(fn (array $values): array => Book::row($values), $people));
}

/** @param  list<int>  $excluded */
function exCheck(User $user, UploadedFile $file, array $excluded = []): TestResponse
{
    return test()->actingAs($user)->withHeader('Accept', 'application/json')
        ->post(route('case-studies.import.preview'), Book::checkFields($file, excluded: $excluded));
}

/**
 * @param  array<int, array<string, string|null>>  $corrections
 * @param  list<int>  $excluded
 */
function exCheckWith(UploadedFile $file, array $corrections, array $excluded): TestResponse
{
    return test()->actingAs(exUser())->withHeader('Accept', 'application/json')
        ->post(route('case-studies.import.preview'), Book::checkFields($file, corrections: $corrections, excluded: $excluded));
}

/**
 * @param  list<int>  $excluded  what the check was made with, which the token covers
 * @param  list<int>|null  $sent  what the save really carries, when it is not the same
 */
function exSave(User $user, UploadedFile $file, array $excluded = [], ?array $sent = null): TestResponse
{
    $fields = Book::storeFields($file, excluded: $excluded);
    $sent === null || $fields['excluded_rows'] = json_encode($sent);

    return test()->actingAs($user)->post(route('case-studies.import.store'), $fields);
}

it('drops an excluded row from the check, so the file passes without the failing row', function () {
    $file = exFile([Book::newPerson(), Book::newPerson(['governorate' => EX_WRONG_PLACE])]);

    exCheck(exUser(), $file)->assertOk()->assertJsonPath('ok', false);
    $json = exCheck(exUser(), $file, [3])->assertOk()->assertJsonPath('ok', true)->json();

    expect($json['errors'])->toBe([])
        ->and($json['summary']['rows'])->toBe(1)
        ->and($json['excluded'])->toBe([3]);
});

it('imports the rest of the file when the only failing row is excluded', function () {
    $badId = FakeNationalId::withChecksum();
    $file = exFile([Book::newPerson(), Book::newPerson(['national_id' => $badId, 'governorate' => EX_WRONG_PLACE]), Book::newPerson()]);

    exSave(exUser(), $file, [3])->assertSessionHasNoErrors()->assertSessionHas('import_result.excluded', [3]);

    expect(CaseStudy::query()->count())->toBe(2)
        ->and(Person::query()->where('national_id', $badId)->exists())->toBeFalse();
});

it('keeps blocking the save while a row that is not excluded has an error', function () {
    $file = exFile([Book::newPerson(['governorate' => EX_WRONG_PLACE]), Book::newPerson(['gender' => 'غير معروف'])]);

    exSave(exUser(), $file, [2])->assertSessionHasErrors('file');

    expect(CaseStudy::query()->count())->toBe(0);
});

it('frees the later row of a repeated id when the first one is excluded', function () {
    $id = FakeNationalId::withChecksum();
    $file = exFile([Book::newPerson(['national_id' => $id]), Book::newPerson(['national_id' => $id])]);

    exCheck(exUser(), $file)->assertOk()->assertJsonPath('ok', false);
    exCheck(exUser(), $file, [2])->assertOk()->assertJsonPath('ok', true);
    exSave(exUser(), $file, [2])->assertSessionHasNoErrors();

    expect(CaseStudy::query()->count())->toBe(1)
        ->and(Person::query()->where('national_id', $id)->count())->toBe(1);
});

it('refuses a save whose excluded rows are not the ones the check was made with', function () {
    $file = exFile([Book::newPerson(), Book::newPerson(['governorate' => EX_WRONG_PLACE])]);

    exSave(exUser(), $file, [3], [])->assertSessionHasErrors(['file' => __('case_study_import.errors.mode_mismatch')]);
    exSave(exUser(), $file, [], [3])->assertSessionHasErrors(['file' => __('case_study_import.errors.mode_mismatch')]);
    exSave(exUser(), $file, [3], [2, 3])->assertSessionHasErrors(['file' => __('case_study_import.errors.mode_mismatch')]);

    expect(Person::query()->count())->toBe(0)
        ->and(CaseStudyImport::query()->count())->toBe(0);
});

it('accepts the same excluded rows in any order', function () {
    $file = exFile([Book::newPerson(['governorate' => EX_WRONG_PLACE]), Book::newPerson(['gender' => 'غير معروف']), Book::newPerson()]);

    exSave(exUser(), $file, [2, 3], [3, 2])->assertSessionHasNoErrors();

    expect(CaseStudy::query()->count())->toBe(1);
});

it('refuses to import when every row is excluded', function () {
    $file = exFile([Book::newPerson(['governorate' => EX_WRONG_PLACE]), Book::newPerson(['gender' => 'غير معروف'])]);

    exCheck(exUser(), $file, [2, 3])->assertOk()->assertJsonPath('ok', false)
        ->assertJsonPath('file_errors.0', __('case_study_import.errors.all_excluded'));
    exSave(exUser(), $file, [2, 3])->assertInvalid(['file']);

    expect(CaseStudy::query()->count())->toBe(0);
});

it('refuses an excluded row the file does not have', function () {
    $file = exFile([Book::newPerson()]);

    exCheck(exUser(), $file, [9])->assertOk()->assertJsonPath('ok', false)
        ->assertJsonPath('file_errors.0', __('case_study_import.errors.exclusion_outside_file'));
    exSave(exUser(), $file, [9])->assertInvalid(['file']);

    expect(Person::query()->count())->toBe(0);
});

it('rejects excluded rows that are not a list of data row numbers', function (string $sent) {
    $fields = [...Book::checkFields(exFile([Book::newPerson()])), 'excluded_rows' => $sent];

    test()->actingAs(exUser())->withHeader('Accept', 'application/json')->post(route('case-studies.import.preview'), $fields)
        ->assertUnprocessable()->assertJsonValidationErrors('excluded_rows');
})->with([
    'text that is not JSON' => ['[2,'],
    'JSON that is a number' => ['5'],
    'the header row' => ['[1]'],
    'a row past the reader limit' => ['[2001]'],
    'a repeated row' => ['[2,2]'],
    'a row that is text' => ['["2"]'],
    'an object' => ['{"a":2}'],
    'a list of lists' => ['[[2],[3]]'],
    'an object among numbers' => ['[2,{"a":1}]'],
    'more than a file can have' => [json_encode(range(2, 502))],
]);

it('records how many rows were excluded and which, and nothing about them', function () {
    $id = FakeNationalId::withChecksum();
    $file = exFile([Book::newPerson(), Book::newPerson(['national_id' => $id, 'full_name' => 'اسم لا يجب أن يظهر', 'governorate' => EX_WRONG_PLACE])]);

    exSave(exUser(), $file, [3])->assertSessionHasNoErrors();

    $entry = Activity::query()->where('event', AuditEvent::Imported->value)->sole();
    $text = json_encode([$entry->description, $entry->properties->toArray()], JSON_UNESCAPED_UNICODE);

    expect($entry->properties['excluded_rows'])->toBe(1)
        ->and($entry->properties['excluded_row_numbers'])->toBe([3])
        ->and($text)->not->toContain($id)->not->toContain('اسم لا يجب')->not->toContain(EX_WRONG_PLACE);
});

it('records no excluded rows for a file saved as it was', function () {
    exSave(exUser(), exFile([Book::newPerson()]))->assertSessionHasNoErrors();

    $entry = Activity::query()->where('event', AuditEvent::Imported->value)->sole();

    expect($entry->properties['excluded_rows'])->toBe(0)
        ->and($entry->properties['excluded_row_numbers'])->toBe([]);
});

it('ignores a row choice and a correction for an excluded row, everywhere', function () {
    $file = exFile([Book::newPerson(), Book::newPerson(['governorate' => EX_WRONG_PLACE])]);
    $typed = [3 => ['full_name' => 'اسم آخر لا يجب أن يظهر']];

    exCheckWith($file, $typed, [3])->assertOk()->assertJsonPath('ok', true)->assertJsonPath('corrected', []);

    $fields = Book::storeFields($file, corrections: $typed, excluded: [3]);
    test()->actingAs(exUser())->post(route('case-studies.import.store'), [...$fields, 'choices' => [3 => 'file']])->assertSessionHasNoErrors();

    $entry = Activity::query()->where('event', AuditEvent::Imported->value)->sole();
    expect(CaseStudy::query()->count())->toBe(1)
        ->and($entry->properties['corrected_cells'])->toBe(0)
        ->and($entry->properties['corrected_rows'])->toBe(0);
});

it('has an Arabic label for every audit detail the exclusion and the corrections add', function (string $key) {
    expect(trans('audit.details.'.$key))->not->toBe('audit.details.'.$key);
})->with(['excluded_rows', 'excluded_row_numbers', 'corrected_cells', 'corrected_rows']);

it('keeps the import closed to a user without the permission, exclusions or not', function () {
    $file = exFile([Book::newPerson()]);
    $user = Form::user(['case_studies.view']);

    exCheck($user, $file, [2])->assertForbidden();
    exSave($user, $file, [2])->assertForbidden();
});

it('does not flash the excluded rows into the session of a failed save', function () {
    $file = exFile([Book::newPerson(['governorate' => EX_WRONG_PLACE]), Book::newPerson(['gender' => 'غير معروف'])]);

    exSave(exUser(), $file, [2])->assertSessionHasErrors('file');

    expect(session()->getOldInput())->toHaveKey('import_type')
        ->and(session()->getOldInput())->not->toHaveKey('excluded_rows');
});
