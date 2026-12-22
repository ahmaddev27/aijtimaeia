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
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CaseImportWorkbook as Book;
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

const GX_WRONG_HOUSING = 'نوع سكن غير معروف';

/** @param  list<array<string, mixed>>  $rows  by column key */
function gxFile(array $rows): UploadedFile
{
    $header = array_values(array_intersect_key(CaseImportColumns::HEADERS, array_flip(GovernorateCaseColumns::KEYS)));
    $cells = array_map(fn (array $values): array => array_map(fn (string $key): mixed => $values[$key] ?? null, GovernorateCaseColumns::KEYS), $rows);

    return new UploadedFile(Book::write($cells, $header), 'cases.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

/** @return array<string, mixed> */
function gxRow(Person $person, array $values = []): array
{
    return ['national_id' => $person->national_id, 'family_size' => 5, 'housing_type' => HousingType::Owned->label(), 'case_description' => 'وصف حالة تجريبي', ...$values];
}

function gxPerson(User $account, array $attributes = []): Person
{
    return Person::factory()->create(['governorate_id' => $account->governorate_id, 'gender' => Gender::Male, 'marital_status' => MaritalStatus::Married, ...$attributes]);
}

/** @param  array<int, array<string, string|null>>  $corrections */
function gxCheck(User $account, UploadedFile $file, array $corrections = []): TestResponse
{
    return test()->actingAs($account)->withHeader('Accept', 'application/json')
        ->post(route('governorate.cases.import.preview'), ['file' => $file, ...gxField($corrections)]);
}

/**
 * The corrections as the one JSON field the page sends.
 *
 * @param  array<int, array<string, string|null>>  $corrections
 * @return array<string, string>
 */
function gxField(array $corrections): array
{
    return $corrections === [] ? [] : ['corrections' => (string) json_encode($corrections, JSON_UNESCAPED_UNICODE)];
}

/** @param  array<int, array<string, string|null>>  $corrections */
function gxSave(User $account, UploadedFile $file, array $corrections = []): TestResponse
{
    return test()->actingAs($account)->post(route('governorate.cases.import.store'), [
        'file' => $file, 'file_sha256' => (string) hash_file('sha256', $file->getRealPath()),
        ...gxField($corrections),
    ]);
}

it('hands the error the cell it is about and accepts the fix on the next check', function () {
    $account = Kit::account();
    $file = gxFile([gxRow(gxPerson($account), ['housing_type' => GX_WRONG_HOUSING])]);

    $error = gxCheck($account, $file)->assertOk()->assertJsonPath('ok', false)->json('errors.0');
    $fixed = gxCheck($account, $file, [2 => ['housing_type' => HousingType::Rented->label(), 'rent_amount' => '300', 'rent_currency' => 'شيكل']])->assertOk();

    expect($error['key'])->toBe('housing_type')
        ->and($error['value'])->toBe(GX_WRONG_HOUSING)
        ->and($fixed->json('ok'))->toBeTrue()
        ->and($fixed->json('corrected'))->toHaveCount(3)
        ->and($fixed->headers->get('Cache-Control'))->toContain('no-store');
});

it('saves the corrected cells, fills what the registry lacks and keeps the file untouched', function () {
    $account = Kit::account();
    $lacking = gxPerson($account, ['gender' => null]);
    $file = gxFile([gxRow($lacking, ['housing_type' => GX_WRONG_HOUSING])]);
    $bytes = file_get_contents($file->getRealPath());

    gxSave($account, $file)->assertSessionHasErrors('file');
    gxSave($account, $file, [2 => ['housing_type' => HousingType::Owned->label(), 'gender' => Gender::Female->label()]])->assertSessionHasNoErrors();

    $case = MemberRequest::query()->sole();
    expect($case->gender)->toBe(Gender::Female)
        ->and($case->housing_type)->toBe(HousingType::Owned)
        ->and(file_get_contents($file->getRealPath()))->toBe($bytes);
});

it('refuses a correction for a row the file does not have, and writes nothing', function () {
    $account = Kit::account();
    $file = gxFile([gxRow(gxPerson($account))]);

    gxCheck($account, $file, [9 => ['family_size' => '3']])->assertOk()->assertJsonPath('ok', false)
        ->assertJsonPath('file_errors.0', __('case_study_import.errors.correction_outside_file'));
    gxSave($account, $file, [9 => ['family_size' => '3']])->assertInvalid(['file']);

    expect(MemberRequest::query()->count())->toBe(0);
});

it('names only the columns of the governorate template', function () {
    $account = Kit::account();
    $file = gxFile([gxRow(gxPerson($account))]);

    foreach (['sender', 'governorate', 'amount', 'sector'] as $key) {
        gxCheck($account, $file, [2 => [$key => 'قيمة']])->assertUnprocessable()->assertJsonValidationErrors('corrections');
    }
});

it('records the number of corrected cells and rows and no cell value', function () {
    $account = Kit::account();
    $file = gxFile([gxRow(gxPerson($account), ['housing_type' => GX_WRONG_HOUSING]), gxRow(gxPerson($account), ['case_description' => 'وصف خاطئ'])]);

    gxSave($account, $file, [2 => ['housing_type' => HousingType::Owned->label()], 3 => ['case_description' => 'وصف مصحح لا يجب أن يظهر']])->assertSessionHasNoErrors();

    $entry = Activity::query()->where('event', AuditEvent::Imported->value)->latest('id')->firstOrFail();
    $text = json_encode([$entry->description, $entry->properties->toArray()], JSON_UNESCAPED_UNICODE);

    expect($entry->properties['corrected_cells'])->toBe(2)
        ->and($entry->properties['corrected_rows'])->toBe(2)
        ->and($text)->not->toContain('وصف مصحح');
});

it('keeps the portal import closed to an account without the permission', function () {
    $file = gxFile([gxRow(gxPerson(Kit::account()))]);
    $user = User::factory()->create();

    gxCheck($user, $file, [2 => ['family_size' => '3']])->assertForbidden();
    gxSave($user, $file, [2 => ['family_size' => '3']])->assertForbidden();
});

it('offers the page the values each list column accepts', function () {
    $this->actingAs(Kit::account())->get(route('governorate.cases.import.create'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('allowed.gender', ['ذكر', 'أنثى'])
            ->has('allowed.housing_type')->has('allowed.marital_status')->has('allowed.currency')
            ->missing('allowed.governorate')->missing('allowed.committee')->missing('allowed.disbursement_source'));
});

it('does not flash the corrections, which hold names and ids, into the session of a failed save', function () {
    $account = Kit::account();
    $file = gxFile([gxRow(gxPerson($account), ['housing_type' => GX_WRONG_HOUSING])]);

    gxSave($account, $file, [2 => ['case_description' => 'وصف لا يجب أن يبقى في الجلسة']])->assertSessionHasErrors('file');

    expect(session()->getOldInput())->toHaveKey('file_sha256')
        ->and(session()->getOldInput())->not->toHaveKey('corrections');
});

it('refuses corrections that are not valid JSON', function () {
    $account = Kit::account();
    $file = gxFile([gxRow(gxPerson($account))]);

    test()->actingAs($account)->withHeader('Accept', 'application/json')
        ->post(route('governorate.cases.import.preview'), ['file' => $file, 'corrections' => "{\"2\":{\"case_description\":\"\xB1\"}}"])
        ->assertUnprocessable()->assertJsonValidationErrors('corrections');
});
