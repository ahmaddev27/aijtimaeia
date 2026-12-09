<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\CaseStudyStatus;
use App\Enums\Gender;
use App\Enums\PersonSource;
use App\Models\CaseStudy;
use App\Models\CaseStudyImport;
use App\Models\Committee;
use App\Models\Governorate;
use App\Models\LookupAlias;
use App\Models\Person;
use App\Models\Region;
use App\Models\Sector;
use App\Models\User;
use App\Services\Import\CaseStudies\CaseImportColumns;
use App\Services\Lookups\LookupMapCache;
use App\Services\OutgoingNumberService;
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

/** @return array<string, string> */
function importSender(): array
{
    return ['sender_type' => 'other', 'sender_name' => 'جهة الاستيراد التجريبية'];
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

function checkFile(User $user, UploadedFile $file, ?array $sender = null): TestResponse
{
    return test()->actingAs($user)->withHeader('Accept', 'application/json')
        ->post(route('case-studies.import.preview'), ['file' => $file, ...($sender ?? importSender())]);
}

/** @param  array<int, string>|null  $choices  Excel row number => ours, file or skip */
function sendFile(User $user, UploadedFile $file, ?string $hash = null, ?array $sender = null, ?array $choices = null): TestResponse
{
    return test()->actingAs($user)->post(route('case-studies.import.store'), [
        'file' => $file, 'file_sha256' => $hash ?? importHash($file), ...($sender ?? importSender()),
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
        Book::newPerson(['family_size' => 0, 'gender' => 'غير معروف']),
        Book::newPerson(['housing_type' => 'إيجار']),
    ]);

    $json = checkFile(importer(), $file)->assertOk()->assertJsonPath('ok', false)->json();
    $errors = collect($json['errors']);

    expect($errors->where('row', 3)->pluck('column')->all())->toContain('عدد أفراد الأسرة', 'الجنس')
        ->and($errors->where('row', 4)->pluck('column')->all())->toContain('قيمة الإيجار', 'عملة الإيجار')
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
    CaseStudy::factory()->create(['person_id' => $person->id]);
    CaseStudy::factory()->disbursed()->create(['person_id' => $person->id]);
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

it('turns a missing required column into a file level error', function () {
    $header = array_values(array_diff(array_values(CaseImportColumns::HEADERS), ['وصف الحالة']));
    $file = Book::upload([Book::row(Book::newPerson())], $header);

    checkFile(importer(), $file)->assertOk()->assertJsonPath('ok', false)
        ->assertJsonPath('file_errors.0', fn (string $message): bool => str_contains($message, 'وصف الحالة'));
});

it('asks for the sender and refuses a file that is not xlsx', function () {
    $file = importFile([Book::newPerson()]);
    $text = UploadedFile::fake()->createWithContent('cases.txt', 'plain');

    checkFile(importer(), $file, [])->assertJsonValidationErrors('sender_type');
    checkFile(importer(), $text)->assertJsonValidationErrors('file');
});

it('imports every row in one go with consecutive numbers, one sender and a snapshot', function () {
    $existing = Person::factory()->create(['gender' => null, 'marital_status' => null, 'full_name' => 'اسم مسجل سابقا']);
    $newId = FakeNationalId::withChecksum();
    $file = importFile([
        Book::newPerson(['national_id' => $existing->national_id, 'full_name' => 'اسم آخر في الملف', 'gender' => 'أنثى']),
        Book::newPerson(['national_id' => $newId, 'full_name' => 'شخص جديد من الملف', 'task_title' => 'مهمة الاستيراد']),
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
        ->and($studies[1]->person_snapshot['task_title'])->toBe('مهمة الاستيراد')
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
    $file = importFile([Book::newPerson(), Book::newPerson(['family_size' => 0]), Book::newPerson()]);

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

it('refuses a file imported before and tells the date', function () {
    $user = importer();
    $file = importFile([Book::newPerson()]);
    sendFile($user, $file)->assertSessionHasNoErrors();

    $preview = checkFile($user, $file)->assertOk()->assertJsonPath('ok', false)->json('file_errors.0');
    sendFile($user, $file)->assertInvalid(['file']);

    expect($preview)->toContain('استُورد من قبل')->and(CaseStudy::query()->count())->toBe(1);
});

it('continues the outgoing numbers of the same sequence', function () {
    DB::transaction(fn () => app(OutgoingNumberService::class)->next(CarbonImmutable::now()));

    sendFile(importer(), importFile([Book::newPerson(), Book::newPerson()]))->assertSessionHasNoErrors();

    expect(CaseStudy::query()->orderBy('outgoing_number')->pluck('outgoing_number')->all())->toBe([2, 3]);
});

it('sends the study from a committee with its printed name', function () {
    $committee = Committee::factory()->create(['name' => 'لجنة المرسل في الاستيراد', 'name_normalized' => 'لجنة المرسل في الاستيراد', 'is_active' => true]);

    sendFile(importer(), importFile([Book::newPerson()]), null, ['sender_type' => 'committee', 'sender_committee_id' => $committee->id])
        ->assertSessionHasNoErrors();

    $study = CaseStudy::query()->firstOrFail();
    expect($study->sender_committee_id)->toBe($committee->id)->and($study->sender_name)->toBe('لجنة المرسل في الاستيراد');
});

it('matches governorate, sector and region by name and by alias', function () {
    $governorate = Governorate::factory()->create();
    $sector = Sector::factory()->create(['governorate_id' => $governorate->id]);
    $region = Region::factory()->create(['sector_id' => $sector->id]);
    LookupAlias::factory()->create(['type' => 'sector', 'scope_id' => $governorate->id, 'alias' => 'اسم بديل للقاطع', 'target_id' => $sector->id]);
    app(LookupMapCache::class)->forgetAll();
    $byName = FakeNationalId::withChecksum();
    $byAlias = FakeNationalId::withChecksum();

    sendFile(importer(), importFile([
        Book::newPerson(['national_id' => $byName, 'governorate' => $governorate->name, 'sector' => $sector->name, 'region' => $region->name]),
        Book::newPerson(['national_id' => $byAlias, 'governorate' => $governorate->name, 'sector' => 'اسم بديل للقاطع']),
    ]))->assertSessionHasNoErrors();

    $first = Person::query()->where('national_id', $byName)->firstOrFail();
    $second = Person::query()->where('national_id', $byAlias)->firstOrFail();

    expect([$first->governorate_id, $first->sector_id, $first->region_id])->toBe([$governorate->id, $sector->id, $region->id])
        ->and([$second->governorate_id, $second->sector_id])->toBe([$governorate->id, $sector->id])
        ->and(CaseStudy::query()->where('person_id', $first->id)->value('governorate_id'))->toBe($governorate->id);
});

it('refuses a sector of another governorate and a name that is not in the lists', function () {
    $governorate = Governorate::factory()->create();
    $other = Sector::factory()->create();
    app(LookupMapCache::class)->forgetAll();

    $errors = collect(checkFile(importer(), importFile([
        Book::newPerson(['governorate' => $governorate->name, 'sector' => $other->name]),
        Book::newPerson(['governorate' => 'محافظة غير موجودة']),
    ]))->json('errors'));

    expect($errors->where('row', 2)->pluck('column')->all())->toContain('القاطع')
        ->and($errors->where('row', 3)->pluck('column')->all())->toContain('المحافظة');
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
        ->assertInertia(fn (Assert $page) => $page->component('case-studies/import')->has('committees'));

    expect($other->import_id)->toBeNull();
});

it('sends the import page and the preview with no-store', function () {
    $user = importer();

    $page = $this->actingAs($user)->get(route('case-studies.import.create'));

    expect($page->headers->get('Cache-Control'))->toContain('no-store');
});
