<?php

use App\Enums\AuditEvent;
use App\Enums\Gender;
use App\Enums\HousingType;
use App\Enums\MaritalStatus;
use App\Models\MemberRequest;
use App\Models\Person;
use App\Models\User;
use App\Services\Governorate\Cases\GovernorateCaseColumns;
use App\Services\Import\CaseStudies\CaseImportColumns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CaseImportWorkbook as Book;
use Tests\Support\FakeNationalId;
use Tests\Support\FakeViteManifest;
use Tests\Support\GovernorateTestKit as Kit;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    IntakeTestKit::useKey();
    FakeViteManifest::install();
});
afterEach(function () {
    FakeViteManifest::remove();
    Book::cleanup();
});

const GEX_WRONG_HOUSING = 'نوع سكن غير معروف';

/** @param  list<array<string, mixed>>  $rows  by column key */
function gexFile(array $rows): UploadedFile
{
    $header = array_values(array_intersect_key(CaseImportColumns::HEADERS, array_flip(GovernorateCaseColumns::KEYS)));
    $cells = array_map(fn (array $values): array => array_map(fn (string $key): mixed => $values[$key] ?? null, GovernorateCaseColumns::KEYS), $rows);

    return new UploadedFile(Book::write($cells, $header), 'cases.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

/** @return array<string, mixed> */
function gexRow(Person $person, array $values = []): array
{
    return ['national_id' => $person->national_id, 'family_size' => 5, 'housing_type' => HousingType::Owned->label(), 'case_description' => 'وصف حالة تجريبي', ...$values];
}

function gexPerson(User $account): Person
{
    return Person::factory()->create(['governorate_id' => $account->governorate_id, 'gender' => Gender::Male, 'marital_status' => MaritalStatus::Married]);
}

/**
 * The excluded rows as the one JSON field the page sends.
 *
 * @param  list<int>  $excluded
 * @return array<string, string>
 */
function gexField(array $excluded): array
{
    return $excluded === [] ? [] : ['excluded_rows' => (string) json_encode($excluded)];
}

/** @param  list<int>  $excluded */
function gexCheck(User $account, UploadedFile $file, array $excluded = []): TestResponse
{
    return test()->actingAs($account)->withHeader('Accept', 'application/json')
        ->post(route('governorate.cases.import.preview'), ['file' => $file, ...gexField($excluded)]);
}

/** @param  list<int>  $excluded */
function gexSave(User $account, UploadedFile $file, array $excluded = []): TestResponse
{
    return test()->actingAs($account)->post(route('governorate.cases.import.store'), [
        'file' => $file, 'file_sha256' => (string) hash_file('sha256', $file->getRealPath()),
        ...gexField($excluded),
    ]);
}

it('drops an excluded row from the check, so the file passes without the failing row', function () {
    $account = Kit::account();
    $file = gexFile([gexRow(gexPerson($account)), gexRow(gexPerson($account), ['housing_type' => GEX_WRONG_HOUSING])]);

    gexCheck($account, $file)->assertOk()->assertJsonPath('ok', false);
    $json = gexCheck($account, $file, [3])->assertOk()->assertJsonPath('ok', true)->json();

    expect($json['errors'])->toBe([])
        ->and($json['summary']['rows'])->toBe(1)
        ->and($json['excluded'])->toBe([3]);
});

it('imports the rest of the file when the only failing row is excluded', function () {
    $account = Kit::account();
    $file = gexFile([gexRow(gexPerson($account)), gexRow(gexPerson($account), ['housing_type' => GEX_WRONG_HOUSING]), gexRow(gexPerson($account))]);

    gexSave($account, $file, [3])->assertSessionHasNoErrors()->assertSessionHas('import_result', ['count' => 2, 'excluded' => [3]]);

    expect(MemberRequest::query()->count())->toBe(2);
});

it('keeps blocking the save while a row that is not excluded has an error', function () {
    $account = Kit::account();
    $file = gexFile([gexRow(gexPerson($account), ['housing_type' => GEX_WRONG_HOUSING]), gexRow(gexPerson($account), ['family_size' => 0])]);

    gexSave($account, $file, [2])->assertInvalid(['file']);

    expect(MemberRequest::query()->count())->toBe(0);
});

it('frees the later row of a repeated id when the first one is excluded', function () {
    $account = Kit::account();
    $person = gexPerson($account);
    $file = gexFile([gexRow($person), gexRow($person)]);

    gexCheck($account, $file)->assertOk()->assertJsonPath('ok', false);
    gexCheck($account, $file, [2])->assertOk()->assertJsonPath('ok', true);
    gexSave($account, $file, [2])->assertSessionHasNoErrors();

    expect(MemberRequest::query()->count())->toBe(1);
});

it('refuses to import when every row is excluded', function () {
    $account = Kit::account();
    $file = gexFile([gexRow(gexPerson($account), ['housing_type' => GEX_WRONG_HOUSING])]);

    gexCheck($account, $file, [2])->assertOk()->assertJsonPath('ok', false)
        ->assertJsonPath('file_errors.0', __('case_study_import.errors.all_excluded'));
    gexSave($account, $file, [2])->assertInvalid(['file']);

    expect(MemberRequest::query()->count())->toBe(0);
});

it('refuses an excluded row the file does not have, and writes nothing', function () {
    $account = Kit::account();
    $file = gexFile([gexRow(gexPerson($account))]);

    gexCheck($account, $file, [9])->assertOk()->assertJsonPath('ok', false)
        ->assertJsonPath('file_errors.0', __('case_study_import.errors.exclusion_outside_file'));
    gexSave($account, $file, [9])->assertInvalid(['file']);

    expect(MemberRequest::query()->count())->toBe(0);
});

it('rejects excluded rows that are not a list of data row numbers', function (string $sent) {
    $account = Kit::account();
    $file = gexFile([gexRow(gexPerson($account))]);

    test()->actingAs($account)->withHeader('Accept', 'application/json')
        ->post(route('governorate.cases.import.preview'), ['file' => $file, 'excluded_rows' => $sent])
        ->assertUnprocessable()->assertJsonValidationErrors('excluded_rows');
})->with([
    'text that is not JSON' => ['[2,'],
    'the header row' => ['[1]'],
    'a row past the reader limit' => ['[2001]'],
    'a repeated row' => ['[2,2]'],
    'an object' => ['{"a":2}'],
    'a list of lists' => ['[[2],[3]]'],
    'an object among numbers' => ['[2,{"a":1}]'],
    'more than a file can have' => [json_encode(range(2, 502))],
]);

it('records how many rows were excluded and which, and nothing about them', function () {
    $account = Kit::account();
    $file = gexFile([gexRow(gexPerson($account)), gexRow(gexPerson($account), ['case_description' => 'وصف لا يجب أن يظهر', 'housing_type' => GEX_WRONG_HOUSING])]);

    gexSave($account, $file, [3])->assertSessionHasNoErrors();

    $entry = Activity::query()->where('event', AuditEvent::Imported->value)->latest('id')->firstOrFail();
    $text = json_encode([$entry->description, $entry->properties->toArray()], JSON_UNESCAPED_UNICODE);

    expect($entry->properties['excluded_rows'])->toBe(1)
        ->and($entry->properties['excluded_row_numbers'])->toBe([3])
        ->and($text)->not->toContain('وصف لا يجب');
});

it('keeps the portal import closed to an account without the permission', function () {
    $file = gexFile([gexRow(gexPerson(Kit::account()))]);
    $user = User::factory()->create();

    gexCheck($user, $file, [2])->assertForbidden();
    gexSave($user, $file, [2])->assertForbidden();
});

it('does not flash the excluded rows into the session of a failed save', function () {
    $account = Kit::account();
    $file = gexFile([gexRow(gexPerson($account), ['housing_type' => GEX_WRONG_HOUSING]), gexRow(gexPerson($account), ['family_size' => 0])]);

    gexSave($account, $file, [2])->assertInvalid(['file']);

    expect(session()->getOldInput())->toHaveKey('file_sha256')
        ->and(session()->getOldInput())->not->toHaveKey('excluded_rows');
});

it('does not ask for a choice on an excluded row that differs from the registry', function () {
    $account = Kit::account();
    $file = gexFile([gexRow(gexPerson($account)), gexRow(gexPerson($account), ['national_id' => FakeNationalId::withChecksum()])]);
    $fields = ['file' => $file, 'file_sha256' => (string) hash_file('sha256', $file->getRealPath()), 'excluded_rows' => '[3]'];

    gexCheck($account, $file, [3])->assertOk()->assertJsonPath('ok', true)->assertJsonPath('diffs.rows', []);
    test()->actingAs($account)->post(route('governorate.cases.import.store'), [...$fields, 'choices' => [3 => 'file']])->assertSessionHasNoErrors();

    expect(MemberRequest::query()->count())->toBe(1);
});
