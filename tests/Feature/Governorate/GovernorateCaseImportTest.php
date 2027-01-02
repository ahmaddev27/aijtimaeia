<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;
use App\Enums\Gender;
use App\Enums\HousingType;
use App\Enums\IdStatus;
use App\Enums\MaritalStatus;
use App\Enums\MemberRequestSource;
use App\Enums\MemberRequestStatus;
use App\Enums\RoleSource;
use App\Models\CaseStudy;
use App\Models\DataReview;
use App\Models\Governorate;
use App\Models\MemberRequest;
use App\Models\Person;
use App\Models\User;
use App\Services\Export\Definitions\GovernorateCaseImportTemplateExport;
use App\Services\Governorate\Cases\GovernorateCaseColumns;
use App\Services\Import\CaseStudies\CaseImportColumns;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\Support\CaseImportWorkbook as Book;
use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;
use Tests\Support\FakeViteManifest;
use Tests\Support\GovernorateTestKit as Kit;
use Tests\Support\IntakeTestKit;
use Tests\Support\StorageSnapshot;

uses(RefreshDatabase::class);

beforeEach(function () {
    IntakeTestKit::useKey();
    FakeViteManifest::install();
});
afterEach(function () {
    FakeViteManifest::remove();
    Book::cleanup();
});

/** @return list<string> the header row of the governorate template */
function gcHeader(): array
{
    return array_values(array_intersect_key(CaseImportColumns::HEADERS, array_flip(GovernorateCaseColumns::KEYS)));
}

/**
 * @param  list<array<string, mixed>>  $rows  by column key
 */
function gcFile(array $rows, ?array $header = null): UploadedFile
{
    $cells = array_map(fn (array $values): array => array_map(fn (string $key): mixed => $values[$key] ?? null, GovernorateCaseColumns::KEYS), $rows);

    return new UploadedFile(Book::write($cells, $header ?? gcHeader()), 'cases.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

/** @return array<string, mixed> a complete row for a person of the registry */
function gcRow(Person $person, array $values = []): array
{
    return [
        'national_id' => $person->national_id,
        'family_size' => 5,
        'housing_type' => HousingType::Owned->label(),
        'case_description' => 'وصف حالة تجريبي',
        ...$values,
    ];
}

function gcPerson(User $account, array $attributes = []): Person
{
    return Person::factory()->create(['governorate_id' => $account->governorate_id, 'gender' => Gender::Male, 'marital_status' => MaritalStatus::Married, ...$attributes]);
}

function gcCheck(User $account, UploadedFile $file): TestResponse
{
    return test()->actingAs($account)->withHeader('Accept', 'application/json')->post(route('governorate.cases.import.preview'), ['file' => $file]);
}

/** @param  array<int, string>|null  $choices  Excel row number => ours, file or skip */
function gcSend(User $account, UploadedFile $file, ?string $hash = null, ?array $choices = null): TestResponse
{
    return test()->actingAs($account)->post(route('governorate.cases.import.store'), [
        'file' => $file, 'file_sha256' => $hash ?? (string) hash_file('sha256', $file->getRealPath()),
        ...($choices === null ? [] : ['choices' => $choices]),
    ]);
}

it('streams the template with the columns of the manual form and no personal data', function () {
    $storage = StorageSnapshot::files();

    $response = $this->actingAs(Kit::account())->get(route('governorate.cases.import.template'))->assertOk();
    $path = tempnam(sys_get_temp_dir(), 'gct');
    file_put_contents($path, $response->streamedContent());
    $reader = new Reader;
    $reader->open($path);
    $names = [];
    $first = null;
    foreach ($reader->getSheetIterator() as $sheet) {
        $names[] = $sheet->getName();
        foreach ($sheet->getRowIterator() as $row) {
            $first ??= $row->toArray();
            break;
        }
    }
    $reader->close();
    unlink($path);

    expect($names)->toBe(['دراسات الحالة', 'التعليمات', 'القيم المسموحة'])
        ->and($first)->toBe(gcHeader())
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(StorageSnapshot::files())->toBe($storage);
    expect(Activity::query()->where('log_name', 'export')->latest('id')->firstOrFail()->properties['type'])->toBe(GovernorateCaseImportTemplateExport::KEY);
});

it('previews a correct file and writes nothing', function () {
    $account = Kit::account();
    $file = gcFile([gcRow(gcPerson($account)), gcRow(gcPerson($account))]);
    $storage = StorageSnapshot::files();

    $response = gcCheck($account, $file)->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('summary.rows', 2)
        ->assertJsonPath('file_sha256', hash_file('sha256', $file->getRealPath()));

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(MemberRequest::query()->count())->toBe(0)
        ->and(DataReview::query()->count())->toBe(0)
        ->and(StorageSnapshot::files())->toBe($storage);
});

it('refuses a file whose columns are not the template', function () {
    $account = Kit::account();

    gcCheck($account, gcFile([gcRow(gcPerson($account))], [...array_slice(gcHeader(), 0, -1), 'عمود غريب']))->assertOk()
        ->assertJsonPath('ok', false)->assertJsonCount(2, 'file_errors');
    gcCheck($account, gcFile([gcRow(gcPerson($account))], [...gcHeader(), CaseImportColumns::HEADERS['governorate']]))->assertOk()
        ->assertJsonPath('ok', false)->assertJsonPath('file_errors.0', __('case_study_import.errors.unknown_column', ['column' => 'M']));
});

it('keeps the sender out of the portal import: no sender column in the template, none required, and one is refused as unknown', function () {
    $account = Kit::account();
    $senderHeader = CaseImportColumns::HEADERS['sender'];
    $withSender = gcFile([gcRow(gcPerson($account))], [...gcHeader(), $senderHeader]);

    $preview = gcCheck($account, gcFile([gcRow(gcPerson($account))]))->assertOk()->assertJsonPath('ok', true);

    expect(gcHeader())->not->toContain($senderHeader)
        ->and($preview->json('senders'))->toBe([]);
    gcCheck($account, $withSender)->assertOk()->assertJsonPath('ok', false)
        ->assertJsonPath('file_errors.0', __('case_study_import.errors.unknown_column', ['column' => 'M']));
});

it('names the row of a duplicate and an open request, and lists an id outside the governorate to skip', function () {
    $account = Kit::account();
    $other = Person::factory()->create(['governorate_id' => Governorate::factory()]);
    $open = gcPerson($account);
    MemberRequest::factory()->create(['governorate_id' => $account->governorate_id, 'person_id' => $open->id, 'status' => MemberRequestStatus::Pending]);
    $good = gcPerson($account);

    $response = gcCheck($account, gcFile([
        gcRow($good), gcRow($other), ['national_id' => FakeNationalId::withChecksum(), ...gcRow($good, ['national_id' => FakeNationalId::withChecksum()])],
        gcRow($open), gcRow($good),
    ]))->assertOk()->assertJsonPath('ok', false);

    $messages = collect($response->json('errors'))->mapWithKeys(fn (array $issue): array => [$issue['row'] => $issue['message']]);
    expect($messages->keys()->all())->toBe([5, 6])
        ->and($messages[5])->toBe(__('governorate_cases.errors.open_request'))
        ->and($messages[6])->toBe(__('case_study_import.errors.duplicate_id', ['row' => 2]))
        ->and($response->json('diffs.counts'))->toBe(['missing' => 2, 'name' => 0, 'other' => 0])
        ->and($response->json('diffs.rows.0'))->toBe(['row' => 3, 'kind' => 'missing', 'allowed' => ['skip'], 'fields' => [], 'study_governorate_only' => false]);
});

it('refuses the row of a person who already has a study this month', function () {
    $this->travelTo('2026-11-15 09:00:00');
    $account = Kit::account();
    $busy = gcPerson($account);
    $free = gcPerson($account);
    CaseStudy::factory()->create(['person_id' => $busy->id, 'letter_date' => '2026-11-01']);
    CaseStudy::factory()->create(['person_id' => $free->id, 'letter_date' => '2026-10-31']);

    $response = gcCheck($account, gcFile([gcRow($free), gcRow($busy)]))->assertOk()->assertJsonPath('ok', false);

    expect($response->json('errors'))->toHaveCount(1)
        ->and($response->json('errors.0.row'))->toBe(3)
        ->and($response->json('errors.0.message'))->toBe(__('case_study_create.errors.same_month', ['month' => 'نوفمبر 2026']));
});

it('asks for the gender the registry lacks, from the file', function () {
    $account = Kit::account();
    $lacking = gcPerson($account, ['gender' => null]);

    gcCheck($account, gcFile([gcRow($lacking)]))->assertOk()->assertJsonPath('ok', false)->assertJsonPath('errors.0.column', 'الجنس');
    gcCheck($account, gcFile([gcRow($lacking, ['gender' => Gender::Female->label()])]))->assertOk()->assertJsonPath('ok', true);
});

it('saves every row accepted at once, in one go, with no ticket', function () {
    $account = Kit::account();
    $first = gcPerson($account);
    $second = gcPerson($account, ['gender' => null]);
    $file = gcFile([gcRow($first, ['task_title' => 'مهمة تجريبية']), gcRow($second, ['gender' => Gender::Female->label(), 'housing_type' => HousingType::Rented->label(), 'rent_amount' => 300, 'rent_currency' => 'شيكل'])]);

    gcSend($account, $file)->assertSessionHasNoErrors()->assertRedirect(route('governorate.cases.import.create'));

    $cases = MemberRequest::query()->orderBy('id')->get();
    expect($cases)->toHaveCount(2)
        ->and($cases->pluck('source')->unique()->all())->toBe([MemberRequestSource::Import])
        ->and($cases->pluck('status')->unique()->all())->toBe([MemberRequestStatus::Approved])
        ->and($cases->pluck('ticket_id')->filter()->all())->toBe([])
        ->and($cases->pluck('active_person_id')->filter()->all())->toBe([])
        ->and($cases->pluck('governorate_id')->unique()->all())->toBe([$account->governorate_id])
        ->and($cases[0]->full_name)->toBe($first->full_name)
        ->and($cases[0]->task_title)->toBe('مهمة تجريبية')
        ->and($cases[1]->gender)->toBe(Gender::Female)
        ->and($cases[1]->rent_amount)->toBe('300.00')
        ->and($cases[1]->search_name)->not->toBe('')
        ->and($cases[0]->reviewed_by)->toBe($account->id);
    expect($second->fresh()->gender)->toBe(Gender::Female);
});

it('shows the imported cases with the accepted requests and lets the governorate pick them for a letter', function () {
    $account = Kit::account();
    $person = gcPerson($account);
    gcSend($account, gcFile([gcRow($person)]))->assertSessionHasNoErrors();
    $case = MemberRequest::query()->sole();

    $this->get(route('governorate.letters.create'))->assertInertia(fn ($page) => $page->where('requests.total', 1)->where('requests.data.0.id', $case->id));
    $this->post(route('governorate.letters.store'), Kit::letterInput([$case->id]))->assertSessionHasNoErrors();

    expect($case->fresh()->letter_id)->not->toBeNull();
});

it('refuses the whole file when one row has an error and saves nothing', function () {
    $account = Kit::account();
    $file = gcFile([gcRow(gcPerson($account)), gcRow(gcPerson($account), ['family_size' => 0]), gcRow(gcPerson($account))]);

    gcSend($account, $file)->assertSessionHasErrors('file');

    expect(MemberRequest::query()->count())->toBe(0);
});

it('refuses a file that changed since the check', function () {
    $account = Kit::account();
    $file = gcFile([gcRow(gcPerson($account))]);

    gcSend($account, $file, str_repeat('a', 64))->assertSessionHasErrors('file');

    expect(MemberRequest::query()->count())->toBe(0);
});

it('refuses the same file the second time, since its people now have an open request', function () {
    $account = Kit::account();
    $file = gcFile([gcRow(gcPerson($account))]);

    gcSend($account, $file)->assertSessionHasNoErrors();
    gcSend($account, $file)->assertSessionHasErrors('file');

    expect(MemberRequest::query()->count())->toBe(1);
});

it('never saves a person of another governorate, whatever the file says', function () {
    $account = Kit::account();
    $other = Person::factory()->create(['governorate_id' => Governorate::factory(), 'gender' => Gender::Male, 'marital_status' => MaritalStatus::Single]);

    gcSend($account, gcFile([gcRow($other)]))->assertSessionHasErrors('file');

    expect(MemberRequest::query()->count())->toBe(0);
});

it('records a difference in the name, phone or gender for review and keeps the registry value', function () {
    $account = Kit::account();
    $person = gcPerson($account, ['phone_primary' => FakePhone::local()]);
    $file = gcFile([gcRow($person, ['full_name' => 'اسم مختلف تماما', 'phone_primary' => FakePhone::local(), 'gender' => Gender::Female->label(), 'marital_status' => MaritalStatus::Single->label()])]);

    $preview = gcCheck($account, $file)->assertOk()->assertJsonPath('ok', true);
    expect($preview->json('diffs.counts'))->toBe(['missing' => 0, 'name' => 1, 'other' => 0])
        ->and(array_column($preview->json('diffs.rows.0.fields'), 'field'))->toBe(['full_name', 'gender', 'marital_status', 'phone_primary']);

    gcSend($account, $file, choices: [2 => 'ours'])->assertSessionHasNoErrors();

    $items = DataReview::query()->orderBy('field')->get();
    expect($items->pluck('field')->all())->toBe(['full_name', 'gender', 'phone_primary'])
        ->and($items->pluck('type')->all())->toBe([DataReviewType::NameConflict, DataReviewType::GenderConflict, DataReviewType::PhoneConflict])
        ->and($items->pluck('status')->unique()->all())->toBe([DataReviewStatus::Open])
        ->and($items->pluck('incoming_source')->unique()->all())->toBe([RoleSource::Manual])
        ->and($items->pluck('person_id')->unique()->all())->toBe([$person->id])
        ->and($items->firstWhere('field', 'full_name')->existing_value)->toBe($person->full_name)
        ->and($items->firstWhere('field', 'full_name')->incoming_value)->toBe('اسم مختلف تماما');

    $fresh = $person->fresh();
    expect($fresh->full_name)->toBe($person->full_name)
        ->and($fresh->phone_primary)->toBe($person->phone_primary)
        ->and($fresh->gender)->toBe(Gender::Male)
        ->and(MemberRequest::query()->sole()->full_name)->toBe($person->full_name);
});

it('writes the file data to the person of the governorate when chosen, audited, with no review item', function () {
    $account = Kit::account();
    $person = gcPerson($account, ['phone_primary' => FakePhone::local()]);
    $file = gcFile([gcRow($person, ['full_name' => 'اسم محدث من الملف'])]);
    $version = DataVersion::current();

    expect(gcCheck($account, $file)->assertOk()->json('diffs.rows.0.allowed'))->toBe(['ours', 'file', 'skip']);

    gcSend($account, $file, choices: [2 => 'file'])->assertSessionHasNoErrors();

    expect($person->fresh()->full_name)->toBe('اسم محدث من الملف')
        ->and(MemberRequest::query()->sole()->full_name)->toBe('اسم محدث من الملف')
        ->and(DataReview::query()->count())->toBe(0)
        ->and(Activity::query()->where('log_name', AuditLogName::Person->value)->where('event', 'updated')->count())->toBe(1)
        ->and(DataVersion::current())->not->toBe($version);
});

it('opens each review item once and adds none when the same differences come in a second import', function () {
    $account = Kit::account();
    $person = gcPerson($account);
    $file = gcFile([gcRow($person, ['full_name' => 'اسم آخر في الملف'])]);

    gcSend($account, $file, choices: [2 => 'ours'])->assertSessionHasNoErrors();
    expect(DataReview::query()->count())->toBe(1);

    MemberRequest::query()->delete();
    gcSend($account, gcFile([gcRow($person, ['full_name' => 'اسم آخر في الملف'])]), choices: [2 => 'ours'])->assertSessionHasNoErrors();

    expect(DataReview::query()->count())->toBe(1);
});

it('skips an id outside the governorate, by default and by choice, and never lets the file choice reach another governorate', function () {
    $account = Kit::account();
    $other = Person::factory()->create(['governorate_id' => Governorate::factory(), 'gender' => Gender::Male, 'marital_status' => MaritalStatus::Single]);
    $good = gcPerson($account);
    $file = gcFile([gcRow($good), gcRow($other, ['full_name' => 'اسم لا يجب أن يصل'])]);

    gcSend($account, $file, choices: [3 => 'file'])->assertSessionHasErrors('file');
    expect(MemberRequest::query()->count())->toBe(0);

    gcSend($account, $file)->assertSessionHasNoErrors();

    expect(MemberRequest::query()->sole()->person_id)->toBe($good->id)
        ->and($other->fresh()->full_name)->toBe($other->full_name);
});

it('imports a case of its own person whose id is kept as typed', function () {
    $account = Kit::account();
    $id = FakeNationalId::withChecksum(false);
    $person = gcPerson($account, ['national_id' => null, 'national_id_raw' => $id, 'id_status' => IdStatus::InvalidChecksum]);

    gcSend($account, gcFile([gcRow($person, ['national_id' => $id])]))->assertSessionHasNoErrors();

    expect(MemberRequest::query()->sole()->person_id)->toBe($person->id);
});

it('refuses the save while a differing row has no choice, and writes nothing', function () {
    $account = Kit::account();
    $person = gcPerson($account);
    $file = gcFile([gcRow($person, ['full_name' => 'اسم آخر في الملف'])]);

    gcSend($account, $file)->assertSessionHasErrors('file');
    gcSend($account, $file, choices: [2 => 'merge'])->assertSessionHasErrors('choices.2');

    expect(MemberRequest::query()->count())->toBe(0)
        ->and($person->fresh()->full_name)->toBe($person->full_name);
});

it('skips a differing row without touching the registry or opening a review item', function () {
    $account = Kit::account();
    $person = gcPerson($account);
    $kept = gcPerson($account);

    gcSend($account, gcFile([gcRow($person, ['full_name' => 'اسم آخر في الملف']), gcRow($kept)]), choices: [2 => 'skip'])->assertSessionHasNoErrors();

    expect(MemberRequest::query()->sole()->person_id)->toBe($kept->id)
        ->and(DataReview::query()->count())->toBe(0)
        ->and($person->fresh()->full_name)->toBe($person->full_name)
        ->and(Activity::query()->where('event', AuditEvent::Imported->value)->sole()->properties['skipped_rows'])->toBe(1);
});

it('opens no review item for values that match the registry', function () {
    $account = Kit::account();
    $person = gcPerson($account);

    gcSend($account, gcFile([gcRow($person, ['full_name' => $person->full_name, 'phone_primary' => $person->phone_primary])]))->assertSessionHasNoErrors();

    expect(DataReview::query()->count())->toBe(0);
});

it('audits the import with counts and the file fingerprint, and no personal data', function () {
    $account = Kit::account();
    $person = gcPerson($account);
    $file = gcFile([gcRow($person, ['full_name' => 'اسم لا يجب أن يظهر'])]);

    gcSend($account, $file, choices: [2 => 'ours'])->assertSessionHasNoErrors();

    $entry = Activity::query()->where('event', AuditEvent::Imported->value)->sole();
    $text = json_encode($entry->getAttributes(), JSON_UNESCAPED_UNICODE);
    expect($text)->toContain(hash_file('sha256', $file->getRealPath()))->not->toContain($person->national_id)->not->toContain($person->full_name)->not->toContain('اسم لا يجب')
        ->and($entry->properties['rows'])->toBe(1)
        ->and($entry->properties['reviews'])->toBe(1)
        ->and($entry->properties['governorate_id'])->toBe($account->governorate_id);
});

it('shows the result of an import on the page without the file', function () {
    $account = Kit::account();
    gcSend($account, gcFile([gcRow(gcPerson($account))]))->assertSessionHasNoErrors();

    $this->get(route('governorate.cases.import.create'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('governorate/cases/import')->where('result.count', 1)->where('max_rows', CaseImportColumns::MAX_ROWS));
});

it('answers 403 to every import route without the add permission', function () {
    $account = Kit::account();
    Role::findByName('governorate_staff')->revokePermissionTo('member_requests.add');
    $file = gcFile([['national_id' => '1']]);
    $this->actingAs($account);

    $this->get(route('governorate.cases.import.create'))->assertForbidden();
    $this->get(route('governorate.cases.import.template'))->assertForbidden();
    $this->post(route('governorate.cases.import.preview'), ['file' => $file], ['Accept' => 'application/json'])->assertForbidden();
    $this->post(route('governorate.cases.import.store'), ['file' => $file])->assertForbidden();
});

it('answers 403 to a main panel user holding the add permission', function () {
    $this->actingAs(Kit::manager(['member_requests.add']));

    $this->get(route('governorate.cases.import.create'))->assertForbidden();
    $this->get(route('governorate.cases.import.template'))->assertForbidden();
});

it('does not serve the template through the shared export route', function () {
    $shared = route('exports.download', ['type' => GovernorateCaseImportTemplateExport::KEY]);

    // A portal account never reaches the main panel's routes, and a staff user meets the 404 of a dedicated route.
    $this->actingAs(Kit::account())->get($shared)->assertRedirect(route('governorate.home'));
    $this->actingAs(Kit::manager(['member_requests.add']))->get($shared)->assertNotFound();
});
