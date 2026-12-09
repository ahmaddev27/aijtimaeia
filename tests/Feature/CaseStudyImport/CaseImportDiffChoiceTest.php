<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\MaritalStatus;
use App\Models\CaseStudy;
use App\Models\CaseStudyImport;
use App\Models\Governorate;
use App\Models\Person;
use App\Models\Sector;
use App\Models\User;
use App\Services\Lookups\LookupMapCache;
use App\Support\DataVersion;
use App\Support\PhoneNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CaseImportWorkbook as Book;
use Tests\Support\CaseStudyFormInput as Form;
use Tests\Support\FakePhone;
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

function dcUser(): User
{
    return Form::user(['case_studies.import', 'case_studies.view', 'persons.create', 'persons.update']);
}

function dcPerson(array $attributes = []): Person
{
    return Person::factory()->create(['gender' => 'male', 'marital_status' => 'married', 'full_name' => 'اسم مسجل في السجل', ...$attributes]);
}

/** @param  list<array<string, mixed>>  $rows  rows by column key */
function dcFile(array $rows): UploadedFile
{
    return Book::upload(array_map(fn (array $values): array => Book::row($values), $rows));
}

function dcCheck(User $user, UploadedFile $file): TestResponse
{
    return test()->actingAs($user)->withHeader('Accept', 'application/json')
        ->post(route('case-studies.import.preview'), ['file' => $file, 'sender_type' => 'other', 'sender_name' => 'جهة تجريبية']);
}

/** @param  array<int, string>|null  $choices  Excel row number => ours, file or skip */
function dcSave(User $user, UploadedFile $file, ?array $choices = null): TestResponse
{
    return test()->actingAs($user)->post(route('case-studies.import.store'), [
        'file' => $file, 'file_sha256' => (string) hash_file('sha256', $file->getRealPath()),
        'sender_type' => 'other', 'sender_name' => 'جهة تجريبية',
        ...($choices === null ? [] : ['choices' => $choices]),
    ]);
}

it('counts the differing rows by kind and shows ours against the file for the differing fields only', function () {
    $phone = FakePhone::local();
    $named = dcPerson();
    $phoned = dcPerson(['full_name' => 'اسم ثابت', 'phone_primary' => FakePhone::local()]);
    $same = dcPerson();
    $file = dcFile([
        Book::newPerson(['national_id' => $named->national_id, 'full_name' => 'اسم آخر في الملف']),
        Book::newPerson(['national_id' => $phoned->national_id, 'full_name' => 'اسم ثابت', 'phone_primary' => $phone, 'marital_status' => MaritalStatus::Single->label()]),
        Book::newPerson(['national_id' => $same->national_id, 'full_name' => $same->full_name]),
        Book::newPerson(),
    ]);

    $json = dcCheck(dcUser(), $file)->assertOk()->assertJsonPath('ok', true)->json('diffs');

    expect($json['counts'])->toBe(['missing' => 1, 'name' => 1, 'other' => 1])
        ->and(array_column($json['rows'], 'row'))->toBe([2, 3, 5])
        ->and($json['rows'][0]['fields'])->toBe([['field' => 'full_name', 'label' => 'الاسم الرباعي', 'ours' => 'اسم مسجل في السجل', 'file' => 'اسم آخر في الملف']])
        ->and(array_column($json['rows'][1]['fields'], 'label'))->toBe(['الحالة الاجتماعية', 'رقم الجوال'])
        ->and($json['rows'][1]['fields'][0])->toMatchArray(['ours' => MaritalStatus::Married->label(), 'file' => MaritalStatus::Single->label()])
        ->and($json['rows'][2]['allowed'])->toBe(['file', 'skip']);
});

it('offers no file choice to a user who may not update people, and refuses a forged one', function () {
    $user = Form::user(['case_studies.import', 'case_studies.view', 'persons.create']);
    $person = dcPerson();
    $file = dcFile([Book::newPerson(['national_id' => $person->national_id, 'full_name' => 'اسم آخر في الملف'])]);

    expect(dcCheck($user, $file)->assertOk()->json('diffs.rows.0.allowed'))->toBe(['ours', 'skip']);

    dcSave($user, $file, [2 => 'file'])->assertInvalid(['file']);

    expect($person->fresh()->full_name)->toBe('اسم مسجل في السجل')
        ->and(CaseStudy::query()->count())->toBe(0);
});

it('keeps ours for a row that chose it and changes nothing', function () {
    $person = dcPerson();
    $file = dcFile([Book::newPerson(['national_id' => $person->national_id, 'full_name' => 'اسم آخر في الملف'])]);

    dcSave(dcUser(), $file, [2 => 'ours'])->assertSessionHasNoErrors();

    expect($person->fresh()->full_name)->toBe('اسم مسجل في السجل')
        ->and(CaseStudy::query()->count())->toBe(1)
        ->and(CaseStudy::query()->sole()->person_snapshot['full_name'])->toBe('اسم مسجل في السجل');
});

it('overwrites the differing fields with the file, audits each change and moves the data version', function () {
    $person = dcPerson(['phone_primary' => FakePhone::local()]);
    $phone = FakePhone::local();
    $file = dcFile([Book::newPerson(['national_id' => $person->national_id, 'full_name' => 'اسم جديد من الملف', 'phone_primary' => $phone])]);
    $version = DataVersion::current();

    dcSave(dcUser(), $file, [2 => 'file'])->assertSessionHasNoErrors();

    $fresh = $person->fresh();
    $entry = Activity::query()->where('log_name', AuditLogName::Person->value)->where('event', AuditEvent::Updated->value)->where('subject_id', $person->id)->sole();
    expect($fresh->full_name)->toBe('اسم جديد من الملف')
        ->and($fresh->phone_primary)->toBe(PhoneNormalizer::normalize($phone))
        ->and($fresh->marital_status->value)->toBe('married')
        ->and($entry->attribute_changes['old']['full_name'])->toBe('اسم مسجل في السجل')
        ->and($entry->attribute_changes['attributes']['full_name'])->toBe('اسم جديد من الملف')
        ->and(CaseStudy::query()->sole()->person_snapshot['full_name'])->toBe('اسم جديد من الملف')
        ->and(DataVersion::current())->toBeGreaterThan($version);
});

it('skips a row: no study, and the registry stays as it was', function () {
    $person = dcPerson();
    $keep = Book::newPerson();
    $file = dcFile([Book::newPerson(['national_id' => $person->national_id, 'full_name' => 'اسم آخر في الملف']), $keep]);

    dcSave(dcUser(), $file, [2 => 'skip'])->assertSessionHasNoErrors();

    expect(CaseStudy::query()->count())->toBe(1)
        ->and($person->fresh()->full_name)->toBe('اسم مسجل في السجل')
        ->and(CaseStudyImport::query()->sole()->rows_count)->toBe(1);
});

it('adds an unknown id as a new person unless the row is skipped', function () {
    $added = Book::newPerson();
    $skipped = Book::newPerson();
    $file = dcFile([$added, $skipped]);

    dcSave(dcUser(), $file, [3 => 'skip'])->assertSessionHasNoErrors();

    expect(Person::query()->where('national_id', $added['national_id'])->exists())->toBeTrue()
        ->and(Person::query()->where('national_id', $skipped['national_id'])->exists())->toBeFalse()
        ->and(CaseStudy::query()->count())->toBe(1);
});

it('adds an unknown id as before when the request has no choices', function () {
    dcSave(dcUser(), dcFile([Book::newPerson(), Book::newPerson()]))->assertSessionHasNoErrors();

    expect(CaseStudy::query()->count())->toBe(2);
});

it('refuses the save while a differing row has no choice, and writes nothing', function () {
    $person = dcPerson();
    $file = dcFile([Book::newPerson(), Book::newPerson(['national_id' => $person->national_id, 'full_name' => 'اسم آخر في الملف'])]);

    dcSave(dcUser(), $file)->assertInvalid('file');
    dcSave(dcUser(), $file, [9 => 'file'])->assertInvalid('file');

    expect(CaseStudy::query()->count())->toBe(0)
        ->and(Person::query()->count())->toBe(1)
        ->and($person->fresh()->full_name)->toBe('اسم مسجل في السجل');
});

it('refuses a choice the row does not allow, an invalid one, and a file where every row is skipped', function () {
    $person = dcPerson();
    $file = dcFile([Book::newPerson(), Book::newPerson(['national_id' => $person->national_id, 'full_name' => 'اسم آخر في الملف'])]);

    dcSave(dcUser(), $file, [2 => 'ours', 3 => 'ours'])->assertInvalid('file');
    dcSave(dcUser(), $file, [2 => 'file', 3 => 'merge'])->assertInvalid('choices.3');
    dcSave(dcUser(), $file, [2 => 'skip', 3 => 'skip'])->assertInvalid('file');

    expect(CaseStudy::query()->count())->toBe(0);
});

it('ignores a file choice for a row that does not differ', function () {
    $person = dcPerson();
    $file = dcFile([Book::newPerson(['national_id' => $person->national_id, 'full_name' => $person->full_name])]);

    dcSave(dcUser(), $file, [2 => 'file'])->assertSessionHasNoErrors();

    expect($person->fresh()->full_name)->toBe('اسم مسجل في السجل')
        ->and(Activity::query()->where('log_name', AuditLogName::Person->value)->where('event', AuditEvent::Updated->value)->count())->toBe(0);
});

it('does not offer the file for a place that would break the hierarchy', function () {
    $governorate = Governorate::factory()->create();
    $sector = Sector::factory()->create(['governorate_id' => $governorate->id]);
    $other = Governorate::factory()->create();
    app(LookupMapCache::class)->forgetAll();
    $person = dcPerson(['governorate_id' => $governorate->id, 'sector_id' => $sector->id]);
    $file = dcFile([Book::newPerson(['national_id' => $person->national_id, 'full_name' => $person->full_name, 'governorate' => $other->name])]);

    $row = dcCheck(dcUser(), $file)->assertOk()->assertJsonPath('ok', true)->json('diffs.rows.0');

    expect($row['allowed'])->toBe(['ours', 'skip'])
        ->and($row['fields'][0])->toMatchArray(['label' => 'المحافظة', 'ours' => $governorate->name, 'file' => $other->name]);
    dcSave(dcUser(), $file, [2 => 'file'])->assertInvalid('file');
});

it('audits the import with counts of skipped and overwritten rows and no person data', function () {
    $person = dcPerson();
    $file = dcFile([Book::newPerson(['national_id' => $person->national_id, 'full_name' => 'اسم لا يجب أن يظهر']), Book::newPerson()]);

    dcSave(dcUser(), $file, [2 => 'file', 3 => 'skip'])->assertSessionHasNoErrors();

    $entry = Activity::query()->where('event', AuditEvent::Imported->value)->sole();
    expect($entry->properties['skipped_rows'])->toBe(1)
        ->and($entry->properties['overwritten_people'])->toBe(1)
        ->and($entry->properties['rows'])->toBe(1)
        ->and(json_encode($entry->properties))->not->toContain($person->national_id)->not->toContain('اسم لا يجب');
});

it('keeps the personal values out of the cache and the session', function () {
    $person = dcPerson();
    $file = dcFile([Book::newPerson(['national_id' => $person->national_id, 'full_name' => 'اسم آخر في الملف'])]);

    $response = dcCheck(dcUser(), $file)->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(json_encode(session()->all()))->not->toContain('اسم آخر في الملف');
});
