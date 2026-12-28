<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\CaseStudySenderType;
use App\Enums\CaseStudyStatus;
use App\Enums\Gender;
use App\Enums\PersonSource;
use App\Models\CaseStudy;
use App\Models\CaseStudyImport;
use App\Models\Committee;
use App\Models\Governorate;
use App\Models\LookupAlias;
use App\Models\Person;
use App\Models\User;
use App\Services\Lookups\LookupMapCache;
use App\Services\OutgoingNumberService;
use App\Support\BusinessTime;
use App\Support\DataVersion;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CaseImportWorkbook as Book;
use Tests\Support\CaseStudyFormInput as Form;
use Tests\Support\FakeNationalId;
use Tests\Support\FakeViteManifest;
use Tests\Support\StorageSnapshot;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    app(LookupMapCache::class)->forgetAll();
});
afterEach(function () {
    FakeViteManifest::remove();
    Book::cleanup();
});

function importer(array $extra = []): User
{
    return Form::user(['case_studies.import', 'case_studies.view', 'persons.create', 'persons.update', ...$extra]);
}

/** @param  list<array<string, mixed>>  $people  rows by column key */
function importFile(array $people): UploadedFile
{
    return Book::upload(array_map(fn (array $values): array => Book::row($values), $people));
}

function importHash(UploadedFile $file): string
{
    return (string) hash_file('sha256', $file->getRealPath());
}

function checkFile(User $user, UploadedFile $file): TestResponse
{
    return test()->actingAs($user)->withHeader('Accept', 'application/json')
        ->post(route('case-studies.import.preview'), Book::checkFields($file));
}

/** @param  array<int, string>|null  $choices  Excel row number => ours, file or skip */
function sendFile(User $user, UploadedFile $file, ?string $hash = null, ?array $choices = null): TestResponse
{
    return test()->actingAs($user)->post(route('case-studies.import.store'), [
        ...Book::storeFields($file, hash: $hash),
        ...($choices === null ? [] : ['choices' => $choices]),
    ]);
}

/** A registry person who already has every field the template can carry, so a row can only be compared with it. */
function filledPerson(array $attributes = []): Person
{
    return Person::factory()->create(['gender' => 'male', 'marital_status' => 'married', ...$attributes]);
}

it('previews a correct file and writes nothing', function () {
    $file = importFile([Book::newPerson(), Book::newPerson()]);
    $storage = StorageSnapshot::files();

    $response = checkFile(importer(), $file)->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('summary.rows', 2)
        ->assertJsonPath('summary.new_people', 2)
        ->assertJsonPath('file_sha256', importHash($file));

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(Person::query()->count())->toBe(0)
        ->and(CaseStudy::query()->count())->toBe(0)
        ->and(CaseStudyImport::query()->count())->toBe(0)
        ->and(StorageSnapshot::files())->toBe($storage);
});

it('names the row and the column of each error and blocks the file', function () {
    $file = importFile([
        Book::newPerson(),
        Book::newPerson(['phone_primary' => '123', 'gender' => 'غير معروف']),
        Book::newPerson(['governorate' => 'محافظة غير موجودة', 'full_name' => null]),
    ]);

    $json = checkFile(importer(), $file)->assertOk()->assertJsonPath('ok', false)->json();
    $errors = collect($json['errors']);

    expect($errors->where('row', 3)->pluck('column')->all())->toContain('رقم الجوال', 'الجنس')
        ->and($errors->where('row', 4)->pluck('column')->all())->toContain('المحافظة', 'الاسم الرباعي')
        ->and($errors->where('row', 2)->all())->toBe([])
        ->and($errors->every(fn (array $error): bool => $error['message'] !== ''))->toBeTrue();
});

it('reports a duplicate id on the later row only', function () {
    $id = FakeNationalId::withChecksum();
    $file = importFile([Book::newPerson(['national_id' => $id]), Book::newPerson(['national_id' => $id])]);

    $errors = collect(checkFile(importer(), $file)->json('errors'));

    expect($errors->pluck('row')->all())->toBe([3])
        ->and($errors->first()['column'])->toBe('رقم الهوية');
});

it('warns about a pending study, previous letters and a new person, and lists a value that differs', function () {
    $person = filledPerson(['full_name' => 'اسم مسجل في السجل']);
    CaseStudy::factory()->create(['person_id' => $person->id, 'letter_date' => '2020-01-15']);
    CaseStudy::factory()->disbursed()->create(['person_id' => $person->id, 'letter_date' => '2020-01-15', 'disbursed_at' => '2020-01-15 10:00:00']);
    $file = importFile([
        Book::newPerson(['national_id' => $person->national_id, 'full_name' => 'اسم مختلف في الملف']),
        Book::newPerson(),
    ]);

    $json = checkFile(importer(), $file)->assertOk()->assertJsonPath('ok', true)->json();
    $warnings = collect($json['warnings']);

    expect($warnings->where('row', 2)->pluck('message')->implode('|'))
        ->toContain('قيد الانتظار')->toContain('كتب سابقة')
        ->and($warnings->where('row', 3)->pluck('message')->implode('|'))->toContain('غير موجود في السجل')
        ->and($json['diffs']['counts'])->toBe(['missing' => 1, 'name' => 1, 'other' => 0])
        ->and($json['diffs']['rows'][0])->toMatchArray(['row' => 2, 'kind' => 'name', 'allowed' => ['ours', 'file', 'skip']])
        ->and($json['diffs']['rows'][0]['fields'])->toBe([['field' => 'full_name', 'label' => 'الاسم الرباعي', 'ours' => 'اسم مسجل في السجل', 'file' => 'اسم مختلف في الملف']])
        ->and($json['diffs']['rows'][1])->toMatchArray(['row' => 3, 'kind' => 'missing', 'allowed' => ['file', 'skip'], 'fields' => []]);
});

it('refuses a new person whose id fails the check and only warns for a person already in the registry under it', function () {
    $known = filledPerson(['national_id' => FakeNationalId::withChecksum(false)]);
    $file = importFile([
        Book::newPerson(['national_id' => FakeNationalId::withChecksum(false)]),
        Book::newPerson(['national_id' => $known->national_id, 'full_name' => $known->full_name]),
    ]);

    $json = checkFile(importer(), $file)->assertOk()->assertJsonPath('ok', false)->json();
    $errors = collect($json['errors']);

    expect($errors->pluck('row')->all())->toBe([2])
        ->and($errors->first()['column'])->toBe('رقم الهوية')
        ->and($errors->first()['message'])->toContain('لا يجتاز التحقق')
        ->and(collect($json['warnings'])->where('row', 3)->pluck('message')->implode('|'))->toContain('لا يجتاز التحقق');

    sendFile(importer(), $file)->assertJsonValidationErrors('file');
    expect(CaseStudy::query()->count())->toBe(0);
});

it('turns a missing required column into a file level error', function () {
    $header = array_values(array_diff(Book::headers(), ['المحافظة']));
    $file = Book::upload([Book::row(Book::newPerson())], $header);

    checkFile(importer(), $file)->assertOk()->assertJsonPath('ok', false)
        ->assertJsonPath('file_errors.0', fn (string $message): bool => str_contains($message, 'المحافظة'));
});

it('refuses a file that is not xlsx and no longer asks for a sender on the screen', function () {
    $text = UploadedFile::fake()->createWithContent('cases.txt', 'plain');

    checkFile(importer(), $text)->assertJsonValidationErrors('file');
    checkFile(importer(), importFile([Book::newPerson()]))->assertOk()->assertJsonPath('ok', true);
});

it('imports every row in one go with consecutive numbers, the sender of each row and a snapshot', function () {
    $existing = Person::factory()->create(['gender' => null, 'marital_status' => null, 'full_name' => 'اسم مسجل سابقا']);
    $newId = FakeNationalId::withChecksum();
    $file = importFile([
        Book::newPerson(['national_id' => $existing->national_id, 'full_name' => 'اسم آخر في الملف', 'gender' => 'أنثى']),
        Book::newPerson(['national_id' => $newId, 'full_name' => 'شخص جديد من الملف']),
    ]);
    $user = importer();
    $version = DataVersion::current();

    sendFile($user, $file, choices: [2 => 'ours'])->assertRedirect(route('case-studies.import.create'))
        ->assertSessionHas('import_result.count', 2);

    $import = CaseStudyImport::query()->firstOrFail();
    $studies = CaseStudy::query()->orderBy('outgoing_number')->get();

    expect($import->rows_count)->toBe(2)->and($import->user_id)->toBe($user->id)
        ->and($import->file_sha256)->toBe(importHash($file))
        ->and($studies->pluck('outgoing_number')->all())->toBe([1, 2])
        ->and($studies->pluck('import_id')->unique()->all())->toBe([$import->id])
        ->and($studies->pluck('status')->unique()->all())->toBe([CaseStudyStatus::Pending])
        ->and($studies->pluck('sender_name')->unique()->all())->toBe(['جهة الاستيراد التجريبية'])
        ->and($studies->pluck('sender_type')->unique()->all())->toBe([CaseStudySenderType::Other])
        ->and($studies->pluck('family_size')->filter()->all())->toBe([])
        ->and($studies->pluck('amount')->filter()->all())->toBe([])
        ->and($studies[1]->person_snapshot['full_name'])->toBe('شخص جديد من الملف')
        ->and($studies[0]->person_snapshot['full_name'])->toBe('اسم مسجل سابقا')
        ->and($existing->fresh()->gender)->toBe(Gender::Female)
        ->and($existing->fresh()->full_name)->toBe('اسم مسجل سابقا')
        ->and(Person::query()->where('national_id', $newId)->firstOrFail()->source)->toBe(PersonSource::Manual)
        ->and(DataVersion::current())->toBeGreaterThan($version);
});

it('audits each study and one import entry that holds counts and the hash but no person data', function () {
    $newId = FakeNationalId::withChecksum();
    $file = importFile([Book::newPerson(['national_id' => $newId, 'full_name' => 'اسم لا يجب أن يظهر']), Book::newPerson()]);

    sendFile(importer(), $file)->assertSessionHasNoErrors();

    $created = Activity::query()->where('log_name', AuditLogName::CaseStudy->value)->where('event', AuditEvent::Created->value)->count();
    $entry = Activity::query()->where('event', AuditEvent::Imported->value)->sole();
    $text = json_encode($entry->getAttributes(), JSON_UNESCAPED_UNICODE);

    expect($created)->toBe(2)
        ->and($text)->toContain(importHash($file))->not->toContain($newId)->not->toContain('اسم لا يجب')
        ->and($entry->properties['rows'])->toBe(2);
});

it('refuses the whole file when one row has an error and writes nothing', function () {
    $file = importFile([Book::newPerson(), Book::newPerson(['gender' => 'غير معروف']), Book::newPerson()]);

    sendFile(importer(), $file)->assertSessionHasErrors('file');

    expect(CaseStudy::query()->count())->toBe(0)
        ->and(Person::query()->count())->toBe(0)
        ->and(CaseStudyImport::query()->count())->toBe(0);
});

it('refuses a file that changed after the check', function () {
    $file = importFile([Book::newPerson()]);

    sendFile(importer(), $file, str_repeat('a', 64))->assertSessionHasErrors('file');

    expect(CaseStudy::query()->count())->toBe(0);
});

it('refuses the same names twice in one month and names each row', function () {
    $user = importer();
    $file = importFile([Book::newPerson(), Book::newPerson()]);
    sendFile($user, $file)->assertSessionHasNoErrors();

    $preview = checkFile($user, $file)->assertOk()->assertJsonPath('ok', false)->assertJsonPath('file_errors', []);
    $errors = collect($preview->json('errors'));
    sendFile($user, $file)->assertInvalid(['file']);

    expect($errors->pluck('row')->all())->toBe([2, 3])
        ->and($errors->pluck('column')->unique()->all())->toBe([null])
        ->and($errors->first()['message'])->toContain('ولا يتكرر الاسم في الشهر نفسه')
        ->and(CaseStudy::query()->count())->toBe(2)
        ->and(CaseStudyImport::query()->count())->toBe(1);
});

it('refuses a name already in the month from another file', function () {
    $user = importer();
    $row = Book::newPerson();
    sendFile($user, importFile([$row]))->assertSessionHasNoErrors();

    $errors = collect(checkFile($user, importFile([Book::newPerson(), $row]))->assertOk()->assertJsonPath('ok', false)->json('errors'));

    expect($errors->pluck('row')->all())->toBe([3]);
});

it('takes the same file again once its studies were deleted', function () {
    $user = importer();
    $file = importFile([Book::newPerson()]);
    sendFile($user, $file)->assertSessionHasNoErrors();
    CaseStudy::query()->sole()->delete();

    checkFile($user, $file)->assertOk()->assertJsonPath('ok', true);
    sendFile($user, $file)->assertSessionHasNoErrors();

    $logged = Activity::query()->where('event', AuditEvent::Imported->value)->get()->map(fn (Activity $entry): mixed => data_get($entry->properties, 'file_sha256'));
    expect(CaseStudy::query()->count())->toBe(1)
        ->and(CaseStudyImport::query()->count())->toBe(2)
        ->and($logged->unique()->all())->toBe([importHash($file)]);
});

it('takes the same file again in the next month', function () {
    $user = importer();
    $file = importFile([Book::newPerson()]);
    $this->travelTo(CarbonImmutable::parse('2026-03-15 10:00:00', 'UTC'));
    sendFile($user, $file)->assertSessionHasNoErrors();

    $this->travelTo(CarbonImmutable::parse('2026-04-15 10:00:00', 'UTC'));
    sendFile($user, $file)->assertSessionHasNoErrors();

    expect(CaseStudy::query()->count())->toBe(2);
});

it('does not count a rejected study of the month', function () {
    $person = filledPerson();
    CaseStudy::factory()->rejected()->create(['person_id' => $person->id, 'letter_date' => BusinessTime::today()->toDateString()]);

    checkFile(importer(), importFile([Book::newPerson(['national_id' => $person->national_id, 'full_name' => $person->full_name])]))
        ->assertOk()->assertJsonPath('ok', true);
});

it('continues the outgoing numbers of the same sequence', function () {
    DB::transaction(fn () => app(OutgoingNumberService::class)->next(CarbonImmutable::now()));

    sendFile(importer(), importFile([Book::newPerson(), Book::newPerson()]))->assertSessionHasNoErrors();

    expect(CaseStudy::query()->orderBy('outgoing_number')->pluck('outgoing_number')->all())->toBe([2, 3]);
});

function importSenderCommittee(string $name, bool $active = true): Committee
{
    return Committee::factory()->create(['name' => $name, 'name_normalized' => $name, 'is_active' => $active]);
}

it('links a sender that is the name of an active committee, with hamza and space variants, and prints its own name', function () {
    $committee = importSenderCommittee('لجنة أبو المرسل في الاستيراد');
    app(LookupMapCache::class)->forgetAll();

    sendFile(importer(), importFile([Book::newPerson(['sender' => '  لجنة   ابو المرسل في الاستيراد '])]))->assertSessionHasNoErrors();

    $study = CaseStudy::query()->firstOrFail();
    expect($study->sender_type)->toBe(CaseStudySenderType::Committee)
        ->and($study->sender_committee_id)->toBe($committee->id)
        ->and($study->sender_name)->toBe('لجنة أبو المرسل في الاستيراد');
});

it('keeps another text as an other sender, trimmed, and shows each row with how it was understood', function () {
    $committee = importSenderCommittee('لجنة المطابقة');
    app(LookupMapCache::class)->forgetAll();
    $file = importFile([Book::newPerson(['sender' => 'لجنة المطابقه']), Book::newPerson(['sender' => ' جهة حرة ']), Book::newPerson(['sender' => 'لجنة المطابقة'])]);

    checkFile(importer(), $file)->assertOk()->assertJsonPath('ok', true)->assertJsonPath('senders', [
        ['row' => 2, 'name' => 'لجنة المطابقة', 'kind' => 'committee'],
        ['row' => 3, 'name' => 'جهة حرة', 'kind' => 'other'],
        ['row' => 4, 'name' => 'لجنة المطابقة', 'kind' => 'committee'],
    ]);

    sendFile(importer(), $file)->assertSessionHasNoErrors();
    $studies = CaseStudy::query()->orderBy('outgoing_number')->get();

    expect($studies->pluck('sender_type')->all())->toBe([CaseStudySenderType::Committee, CaseStudySenderType::Other, CaseStudySenderType::Committee])
        ->and($studies->pluck('sender_committee_id')->all())->toBe([$committee->id, null, $committee->id])
        ->and($studies->pluck('sender_name')->all())->toBe(['لجنة المطابقة', 'جهة حرة', 'لجنة المطابقة']);
});

it('shows a governorate written as the sender as a governorate in the check and keeps it as another sender', function () {
    Governorate::factory()->create(['name' => 'السهل', 'name_normalized' => 'السهل']);
    app(LookupMapCache::class)->forgetAll();
    $file = importFile([Book::newPerson(['sender' => 'محافظة السهل']), Book::newPerson(['sender' => 'جهة حرة'])]);

    checkFile(importer(), $file)->assertOk()->assertJsonPath('ok', true)->assertJsonPath('senders', [
        ['row' => 2, 'name' => 'السهل', 'kind' => 'governorate'],
        ['row' => 3, 'name' => 'جهة حرة', 'kind' => 'other'],
    ]);

    sendFile(importer(), $file)->assertSessionHasNoErrors();

    expect(CaseStudy::query()->orderBy('outgoing_number')->pluck('sender_type')->all())->toBe([CaseStudySenderType::Other, CaseStudySenderType::Other]);
});

it('never links the name of an inactive committee', function () {
    importSenderCommittee('لجنة موقوفة للاستيراد', active: false);
    app(LookupMapCache::class)->forgetAll();

    sendFile(importer(), importFile([Book::newPerson(['sender' => 'لجنة موقوفة للاستيراد'])]))->assertSessionHasNoErrors();

    $study = CaseStudy::query()->firstOrFail();
    expect($study->sender_type)->toBe(CaseStudySenderType::Other)
        ->and($study->sender_committee_id)->toBeNull()
        ->and($study->sender_name)->toBe('لجنة موقوفة للاستيراد');
});

it('needs a sender in every row, within 150 characters and as plain text', function () {
    $file = importFile([Book::newPerson(['sender' => null]), Book::newPerson(['sender' => str_repeat('ا', 151)]), Book::newPerson(['sender' => 'جهة <b>']), Book::newPerson(['sender' => str_repeat('ا', 150)])]);

    $errors = checkFile(importer(), $file)->assertOk()->assertJsonPath('ok', false)->json('errors');

    expect(array_map(fn (array $e): array => [$e['row'], $e['column']], $errors))->toBe([[2, 'الجهة المرسلة'], [3, 'الجهة المرسلة'], [4, 'الجهة المرسلة']])
        ->and($errors[0]['message'])->toBe('القيمة مطلوبة.')
        ->and(json_encode(array_column($errors, 'message'), JSON_UNESCAPED_UNICODE))->not->toContain('<b>');
    sendFile(importer(), $file)->assertInvalid(['file']);
    expect(CaseStudy::query()->count())->toBe(0);
});

it('tells a file made with the old template to download the new one', function () {
    $header = array_values(array_diff(Book::headers(), ['الجهة المرسلة']));
    $row = Book::newPerson();
    unset($row['sender']);
    $file = Book::upload([Book::row($row)], $header);

    $message = checkFile(importer(), $file)->assertOk()->assertJsonPath('ok', false)->json('file_errors.0');

    expect($message)->toContain('الجهة المرسلة')->toContain('نزّل النموذج الجديد');
});

it('keeps the number of queries the same whatever the senders are', function () {
    importSenderCommittee('لجنة الاستعلامات');
    app(LookupMapCache::class)->forgetAll();
    $user = importer();
    $count = function (array $senders) use ($user): int {
        $file = importFile(array_map(fn (string $sender): array => Book::newPerson(['sender' => $sender]), $senders));
        DB::flushQueryLog();
        DB::enableQueryLog();
        sendFile($user, $file)->assertSessionHasNoErrors();

        return count(DB::getQueryLog());
    };

    $count(['جهة تسخين']);
    $same = $count(['جهة ا', 'جهة ا', 'جهة ا', 'جهة ا']);
    $mixed = $count(['لجنة الاستعلامات', 'جهة ب', 'جهة ج', 'لجنة الاستعلامات']);

    expect($mixed)->toBe($same)->and(CaseStudy::query()->count())->toBe(9);
});

it('audits the sender names of the import and keeps the old single name readable', function () {
    sendFile(importer(), importFile([Book::newPerson(['sender' => 'جهة أولى']), Book::newPerson(['sender' => 'جهة ثانية']), Book::newPerson(['sender' => 'جهة أولى'])]))->assertSessionHasNoErrors();

    $entry = Activity::query()->where('event', AuditEvent::Imported->value)->sole();

    expect($entry->properties['senders_count'])->toBe(2)->and($entry->properties['sender_names'])->toBe('جهة أولى، جهة ثانية')
        ->and(trans('audit.details.sender_name'))->not->toBe('audit.details.sender_name');
});

it('matches the governorate by name and by alias and keeps it on the person and the study', function () {
    $governorate = Governorate::factory()->create();
    LookupAlias::factory()->create(['type' => 'governorate', 'scope_id' => 0, 'alias' => 'اسم بديل للمحافظة', 'target_id' => $governorate->id]);
    app(LookupMapCache::class)->forgetAll();
    $byName = FakeNationalId::withChecksum();
    $byAlias = FakeNationalId::withChecksum();

    sendFile(importer(), importFile([
        Book::newPerson(['national_id' => $byName, 'governorate' => $governorate->name]),
        Book::newPerson(['national_id' => $byAlias, 'governorate' => 'اسم بديل للمحافظة']),
    ]))->assertSessionHasNoErrors();

    $first = Person::query()->where('national_id', $byName)->firstOrFail();
    $second = Person::query()->where('national_id', $byAlias)->firstOrFail();

    expect([$first->governorate_id, $first->sector_id, $first->region_id])->toBe([$governorate->id, null, null])
        ->and($second->governorate_id)->toBe($governorate->id)
        ->and(CaseStudy::query()->where('person_id', $first->id)->value('governorate_id'))->toBe($governorate->id);
});

it('needs a governorate in every row and refuses a name that is not in the list', function () {
    $errors = collect(checkFile(importer(), importFile([
        Book::newPerson(['governorate' => null]),
        Book::newPerson(['governorate' => 'محافظة غير موجودة']),
    ]))->json('errors'));

    expect($errors->where('row', 2)->pluck('column')->all())->toBe(['المحافظة'])
        ->and($errors->where('row', 2)->first()['message'])->toBe('القيمة مطلوبة.')
        ->and($errors->where('row', 3)->pluck('column')->all())->toBe(['المحافظة']);
});

it('lets a user without the permission to add people only skip an unknown id, and does not block the save', function () {
    $user = Form::user(['case_studies.import']);
    $known = filledPerson();
    $file = importFile([Book::newPerson(['national_id' => $known->national_id]), Book::newPerson()]);

    $json = checkFile($user, $file)->assertJsonPath('ok', true)->json();

    $unknown = collect($json['diffs']['rows'])->firstWhere('kind', 'missing');

    expect($json['errors'])->toBe([])
        ->and($unknown['row'])->toBe(3)
        ->and($unknown['allowed'])->toBe(['skip']);
});

it('refuses a forged file choice on an unknown id for a user without the permission to add people', function () {
    $user = Form::user(['case_studies.import']);
    $file = importFile([Book::newPerson()]);

    sendFile($user, $file, choices: [2 => 'file'])->assertInvalid(['file']);

    expect(Person::query()->count())->toBe(0)
        ->and(CaseStudy::query()->count())->toBe(0);
});

it('requires gender and marital status only when the registry has none', function () {
    $known = filledPerson();
    $blank = Person::factory()->create(['gender' => null, 'marital_status' => null]);
    $file = importFile([
        Book::newPerson(['national_id' => $known->national_id, 'gender' => null, 'marital_status' => null]),
        Book::newPerson(['national_id' => $blank->national_id, 'gender' => null, 'marital_status' => null]),
    ]);

    $errors = collect(checkFile(importer(), $file)->json('errors'));

    expect($errors->pluck('row')->unique()->all())->toBe([3])
        ->and($errors->pluck('column')->all())->toContain('الجنس', 'الحالة الاجتماعية');
});

it('never overwrites a field someone filled after the check', function () {
    $blank = Person::factory()->create(['gender' => null, 'marital_status' => 'married']);
    $file = importFile([Book::newPerson(['national_id' => $blank->national_id, 'gender' => 'ذكر'])]);
    $filled = false;

    // The analysis counts the studies of the people last: fill the field right after that read, before the write locks them.
    DB::listen(function ($query) use (&$filled, $blank): void {
        if (! $filled && str_contains($query->sql, 'from `case_studies`')) {
            $filled = true;
            DB::table('persons')->where('id', $blank->id)->update(['gender' => 'female']);
        }
    });

    sendFile(importer(), $file, choices: [2 => 'ours'])->assertSessionHasNoErrors();

    expect($filled)->toBeTrue()
        ->and($blank->fresh()->gender)->toBe(Gender::Female);
});

it('refuses a second import of the same user while the first one holds the lock', function () {
    $user = importer();
    $lock = Cache::lock('case-study-import:user:'.$user->id, 30);
    $lock->get();

    sendFile($user, importFile([Book::newPerson()]))->assertSessionHasErrors('file');
    expect(CaseStudy::query()->count())->toBe(0);

    $lock->release();
    sendFile($user, importFile([Book::newPerson()]))->assertSessionHasNoErrors();
    expect(CaseStudy::query()->count())->toBe(1);
});

it('filters the list by the import and shows the page of the import', function () {
    $user = importer();
    $other = CaseStudy::factory()->create();
    sendFile($user, importFile([Book::newPerson(), Book::newPerson()]))->assertSessionHasNoErrors();
    $import = CaseStudyImport::query()->firstOrFail();

    $this->get(route('case-studies.index', ['import_id' => $import->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('studies.total', 2)
            ->where('filters.import_id', $import->id)
            ->where('can.import', true));
    $this->get(route('case-studies.index'))->assertInertia(fn (Assert $page) => $page->where('studies.total', 3));
    $this->get(route('case-studies.import.create'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('case-studies/import')->missing('committees'));

    expect($other->import_id)->toBeNull();
});

it('sends the import page and the preview with no-store', function () {
    $user = importer();

    $page = $this->actingAs($user)->get(route('case-studies.import.create'));

    expect($page->headers->get('Cache-Control'))->toContain('no-store');
});
