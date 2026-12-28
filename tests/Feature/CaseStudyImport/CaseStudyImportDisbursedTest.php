<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\CaseImportType;
use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Models\BudgetFund;
use App\Models\CaseStudy;
use App\Models\Correspondence;
use App\Models\Governorate;
use App\Models\User;
use App\Services\Budgets\BudgetMonth;
use App\Services\Budgets\BudgetPeriod;
use App\Services\Budgets\BudgetReportService;
use App\Services\CaseStudies\CaseStudyPresenter;
use App\Services\CaseStudies\RepeatedStudy;
use App\Services\CaseStudyEditService;
use App\Services\Correspondences\LetterReason;
use App\Services\Lookups\LookupMapCache;
use App\Services\Pdf\CorrespondencePhraseBuilder;
use App\Support\BusinessTime;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\BudgetTestKit as Kit;
use Tests\Support\CaseImportWorkbook as Book;
use Tests\Support\CaseStudyFormInput as Form;
use Tests\Support\CorrespondenceHelpers as Corr;
use Tests\Support\EditStudyKit as Edit;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    Cache::flush();
    Kit::seedFunds();
    app(LookupMapCache::class)->forgetAll();
});
afterEach(function () {
    FakeViteManifest::remove();
    Book::cleanup();
});

function disbursingImporter(): User
{
    return Form::user(['case_studies.import', 'case_studies.view', 'case_studies.print', 'persons.create', 'disbursements.approve']);
}

/** @param  list<array<string, mixed>>  $people  rows by column key */
function disbursedFile(array $people): UploadedFile
{
    return Book::upload(array_map(fn (array $values): array => Book::row($values), $people));
}

function previewDisbursed(User $user, UploadedFile $file, ?string $on = null): TestResponse
{
    return test()->actingAs($user)->withHeader('Accept', 'application/json')
        ->post(route('case-studies.import.preview'), Book::checkFields($file, CaseImportType::Disbursed, $on));
}

function saveDisbursed(User $user, UploadedFile $file, ?string $on = null): TestResponse
{
    return test()->actingAs($user)->post(route('case-studies.import.store'), Book::storeFields($file, CaseImportType::Disbursed, $on));
}

it('writes a disbursed file as disbursed studies on the chosen day with the audit trail and one data version', function () {
    $user = disbursingImporter();
    $file = disbursedFile([Book::disbursedPerson(), Book::disbursedPerson(['full_name' => 'اسم ثان للاستيراد'])]);
    $version = DataVersion::current();

    previewDisbursed($user, $file, '2026-02-10')->assertOk()->assertJsonPath('ok', true)->assertJsonStructure(['import_token']);
    saveDisbursed($user, $file, '2026-02-10')->assertSessionHasNoErrors();

    $studies = CaseStudy::query()->orderBy('outgoing_number')->get();
    expect($studies)->toHaveCount(2)
        ->and($studies->every(fn (CaseStudy $study): bool => $study->status === CaseStudyStatus::Disbursed))->toBeTrue()
        ->and($studies->first()->amount)->toBe('150.00')
        ->and($studies->first()->currency)->toBe(Currency::Ils)
        ->and($studies->first()->disbursed_by)->toBe($user->id)
        ->and($studies->first()->disbursed_at->setTimezone(BusinessTime::zone())->toDateString())->toBe('2026-02-10')
        ->and($studies->first()->case_description)->toBeNull()
        ->and($studies->first()->housing_type)->toBeNull()
        ->and($studies->first()->family_size)->toBeNull()
        ->and($studies->pluck('outgoing_number')->all())->toBe([$studies->first()->outgoing_number, $studies->first()->outgoing_number + 1])
        ->and(Activity::query()->where('log_name', AuditLogName::CaseStudy->value)->where('event', AuditEvent::Created->value)->count())->toBe(2)
        ->and(Activity::query()->where('log_name', AuditLogName::CaseStudy->value)->where('event', AuditEvent::StatusChanged->value)->count())->toBe(2)
        ->and(DataVersion::current())->toBeGreaterThan($version);
});

it('puts the imported studies in the monthly sheet of the chosen month and not another', function () {
    $governorate = Book::governorate();
    $file = disbursedFile([Book::disbursedPerson()]);

    saveDisbursed(disbursingImporter(), $file, '2026-02-10')->assertSessionHasNoErrors();
    Cache::flush();

    $sheet = fn (int $month): array => app(BudgetReportService::class)->report(new BudgetPeriod(new BudgetMonth(2026, $month), Currency::Ils));
    $row = fn (array $report): array => collect($report['rows'])->firstWhere('key', Kit::governorateLine($governorate->id)->key()) ?? [];

    expect($row($sheet(2))['spent'])->toBe('150.00')
        ->and($row($sheet(1))['spent'] ?? '0.00')->toBe('0.00')
        ->and($row($sheet(3))['spent'] ?? '0.00')->toBe('0.00');
});

it('maps the disbursement source to a fund, a governorate or the own governorate', function () {
    $other = Governorate::factory()->create(['name' => 'محافظة السهل']);
    app(LookupMapCache::class)->forgetAll();
    $file = disbursedFile([
        Book::disbursedPerson(['disbursement_source' => Kit::CENTRAL]),
        Book::disbursedPerson(['disbursement_source' => $other->name]),
        Book::disbursedPerson(['disbursement_source' => Book::GOVERNORATE]),
        Book::disbursedPerson(),
    ]);

    saveDisbursed(disbursingImporter(), $file)->assertSessionHasNoErrors();

    $byRow = CaseStudy::query()->orderBy('outgoing_number')->get();
    expect($byRow[0]->budget_fund_id)->toBe(Kit::fund(Kit::CENTRAL)->id)
        ->and($byRow[0]->budget_governorate_id)->toBeNull()
        ->and($byRow[1]->budget_fund_id)->toBeNull()
        ->and($byRow[1]->budget_governorate_id)->toBe($other->id)
        ->and($byRow[2]->budget_fund_id)->toBeNull()
        ->and($byRow[2]->budget_governorate_id)->toBeNull()
        ->and($byRow[3]->budget_governorate_id)->toBeNull();
});

it('refuses the whole file when one row has no amount, no currency or a bad disbursement source', function (array $bad) {
    $file = disbursedFile([Book::disbursedPerson(), Book::disbursedPerson($bad)]);

    $errors = previewDisbursed(disbursingImporter(), $file)->assertOk()->assertJsonPath('ok', false)->json('errors');
    saveDisbursed(disbursingImporter(), $file)->assertInvalid('file');

    expect($errors)->not->toBeEmpty()
        ->and(collect($errors)->pluck('row')->unique()->all())->toBe([3])
        ->and(CaseStudy::query()->count())->toBe(0);
})->with([
    'no amount' => [['amount' => null]],
    'no currency' => [['currency' => null]],
    'unknown source' => [['disbursement_source' => 'جهة لا وجود لها']],
]);

it('refuses a source that is an inactive fund', function () {
    BudgetFund::query()->create(['name' => 'صندوق متوقف', 'sort_order' => 9, 'is_active' => false]);
    $file = disbursedFile([Book::disbursedPerson(['disbursement_source' => 'صندوق متوقف'])]);

    previewDisbursed(disbursingImporter(), $file)->assertOk()->assertJsonPath('ok', false);
});

it('refuses a future day and a missing day', function () {
    $file = disbursedFile([Book::disbursedPerson()]);
    $user = disbursingImporter();

    $this->actingAs($user)->post(route('case-studies.import.preview'), Book::checkFields($file, CaseImportType::Disbursed, now()->addDays(2)->toDateString()))
        ->assertInvalid('disbursed_on');
    $this->post(route('case-studies.import.preview'), ['file' => $file, 'import_type' => 'disbursed'])->assertInvalid('disbursed_on');
    $this->post(route('case-studies.import.preview'), ['file' => $file])->assertInvalid('import_type');
});

it('refuses a store whose type or day differs from the one that was checked', function () {
    $user = disbursingImporter();
    $file = disbursedFile([Book::disbursedPerson()]);
    $fields = Book::storeFields($file, CaseImportType::Disbursed, '2026-02-10');

    $this->actingAs($user)->post(route('case-studies.import.store'), [...$fields, 'disbursed_on' => '2026-03-10'])->assertInvalid('file');
    $this->post(route('case-studies.import.store'), [...$fields, 'import_token' => str_repeat('a', 64)])->assertInvalid('file');
    expect(CaseStudy::query()->count())->toBe(0);
});

it('refuses money columns in a pending file', function () {
    $file = disbursedFile([Book::newPerson(['amount' => 100, 'currency' => 'شيكل'])]);

    $this->actingAs(disbursingImporter())->withHeader('Accept', 'application/json')
        ->post(route('case-studies.import.preview'), Book::checkFields($file))
        ->assertOk()->assertJsonPath('ok', false);
});

it('needs the disbursement permission for a disbursed file', function () {
    $file = disbursedFile([Book::disbursedPerson()]);
    $user = Form::user(['case_studies.import', 'case_studies.view', 'persons.create']);

    $this->actingAs($user)->post(route('case-studies.import.preview'), Book::checkFields($file, CaseImportType::Disbursed))->assertForbidden();
    $this->get(route('case-studies.import.create'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('types', 1)->has('today'));
});

it('offers both types to a user who may disburse', function () {
    $this->actingAs(disbursingImporter())->get(route('case-studies.import.create'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('types', 2)->has('today'));
});

it('refuses a file made with the old template and asks for the new one', function () {
    $header = ['الاسم الرباعي', 'رقم الهوية', 'القطاع', 'المنطقة', 'حجم الأسرة', 'نوع السكن', 'وصف الحالة'];
    $path = Book::write([array_fill(0, count($header), 'x')], $header);

    $message = $this->actingAs(disbursingImporter())->withHeader('Accept', 'application/json')
        ->post(route('case-studies.import.preview'), Book::checkFields(new UploadedFile($path, 'cases.xlsx', null, null, true)))
        ->assertOk()->assertJsonPath('ok', false)->json('file_errors');

    expect($message)->toHaveCount(1)->and($message[0])->toContain('النموذج');
});

it('prints a letter for an imported disbursed study with no description, housing or family size', function () {
    $user = disbursingImporter();
    saveDisbursed($user, disbursedFile([Book::disbursedPerson()]))->assertSessionHasNoErrors();
    $study = CaseStudy::query()->sole();

    $pdf = $this->actingAs($user)->get(route('case-studies.letter', $study))->assertOk()->streamedContent();

    expect(substr($pdf, 0, 5))->toBe('%PDF-')
        ->and(LetterReason::from($study->case_description))->toBe(CorrespondencePhraseBuilder::DEFAULT_REASON);
});

it('shows, edits and compares a study that has no description, housing or family size', function () {
    $user = disbursingImporter();
    saveDisbursed($user, disbursedFile([Book::disbursedPerson()]))->assertSessionHasNoErrors();
    $study = CaseStudy::query()->with('person')->sole();

    $shown = app(CaseStudyPresenter::class)->show($study);
    $form = app(CaseStudyEditService::class)->formData($study->id);

    expect($shown['housing_type'])->toBeNull()
        ->and($shown['family_size'])->toBeNull()
        ->and($form['values']['housing_type'])->toBe('')
        ->and($form['values']['case_description'])->toBe('')
        ->and(app(RepeatedStudy::class)->isComplete($study))->toBeFalse();
});

it('refuses the store of a disbursed file without the disbursement permission', function () {
    $file = disbursedFile([Book::disbursedPerson()]);
    $user = Form::user(['case_studies.import', 'case_studies.view', 'persons.create']);

    $this->actingAs($user)->post(route('case-studies.import.store'), Book::storeFields($file, CaseImportType::Disbursed))->assertForbidden();
    expect(CaseStudy::query()->count())->toBe(0);
});

it('gives a row error for a source name that is both a fund and a governorate', function () {
    BudgetFund::query()->create(['name' => 'محافظة السهل', 'sort_order' => 8, 'is_active' => true]);
    Governorate::factory()->create(['name' => 'محافظة السهل']);
    app(LookupMapCache::class)->forgetAll();
    $file = disbursedFile([Book::disbursedPerson(['disbursement_source' => 'محافظة السهل'])]);

    $errors = previewDisbursed(disbursingImporter(), $file)->assertOk()->assertJsonPath('ok', false)->json('errors');

    expect(collect($errors)->pluck('row')->all())->toBe([2]);
});

it('refuses to replay the token of a file that was already imported', function () {
    $user = disbursingImporter();
    $file = disbursedFile([Book::disbursedPerson()]);

    saveDisbursed($user, $file)->assertSessionHasNoErrors();
    saveDisbursed($user, $file)->assertInvalid('file');

    expect(CaseStudy::query()->count())->toBe(1);
});

it('counts a disbursed study in the month of its payment day', function () {
    $user = disbursingImporter();
    $file = disbursedFile([Book::disbursedPerson()]);
    $this->travelTo('2026-04-15 10:00:00');
    saveDisbursed($user, $file, '2026-03-31')->assertSessionHasNoErrors();

    previewDisbursed($user, $file, '2026-03-01')->assertOk()->assertJsonPath('ok', false)->assertJsonPath('errors.0.row', 2);
    previewDisbursed($user, $file, '2026-04-01')->assertOk()->assertJsonPath('ok', true);
    saveDisbursed($user, $file, '2026-04-01')->assertSessionHasNoErrors();

    expect(CaseStudy::query()->count())->toBe(2);
});

it('records the created entry as pending and sets updated_by for a disbursed import', function () {
    $user = disbursingImporter();
    saveDisbursed($user, disbursedFile([Book::disbursedPerson()]))->assertSessionHasNoErrors();

    $created = Activity::query()->where('event', AuditEvent::Created->value)->where('log_name', AuditLogName::CaseStudy->value)->sole();

    expect($created->attribute_changes['attributes']['status'] ?? null)->toBe(CaseStudyStatus::Pending->value)
        ->and(CaseStudy::query()->sole()->updated_by)->toBe($user->id);
});

it('prints the fixed reason on the correspondence of an imported disbursed study with no description', function () {
    Corr::recipient();
    saveDisbursed(disbursingImporter(), disbursedFile([Book::disbursedPerson()]))->assertSessionHasNoErrors();
    $study = CaseStudy::query()->sole();

    $this->actingAs(Corr::user())->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$study->id]])
        ->assertSessionHasNoErrors();

    expect(Correspondence::query()->sole()->reason)->toBe(CorrespondencePhraseBuilder::DEFAULT_REASON);
});

it('keeps one moment, never in the future, for an import dated today and made before midday', function () {
    Corr::recipient();
    $this->travelTo(Edit::local('2026-12-05 08:30:00'));
    saveDisbursed(disbursingImporter(), disbursedFile([Book::disbursedPerson(), Book::disbursedPerson()]), '2026-12-05')
        ->assertSessionHasNoErrors();

    expect(CaseStudy::query()->get()->map(fn (CaseStudy $study): string => Edit::paidAt($study))->unique()->values()->all())
        ->toBe([Edit::stored('2026-12-05 08:30:00')]);

    $study = CaseStudy::query()->orderBy('id')->firstOrFail();
    $this->travelTo(Edit::local('2026-12-05 09:10:00'));
    $clerk = Edit::clerk();
    $letter = Edit::letter($clerk, $study);

    Edit::save($clerk, $study, Edit::money($clerk, $study, ['amount' => '175']))->assertSessionHasNoErrors();

    expect($letter->fresh()->total_amount)->toBe('175.00')->and(Edit::line($letter, $study)->amount)->toBe('175.00');
    $this->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$study->id]])
        ->assertSessionHasErrors('study_ids');
});

it('fixes the amount of an imported study without inventing its empty fields, and still refuses the same file', function () {
    $importer = disbursingImporter();
    $file = disbursedFile([Book::disbursedPerson()]);
    saveDisbursed($importer, $file)->assertSessionHasNoErrors();
    $study = CaseStudy::query()->sole();
    $editor = Edit::editor();

    Edit::save($editor, $study, Edit::money($editor, $study, ['amount' => '200']), [
        'family_size' => '', 'housing_type' => '', 'case_description' => '',
    ])->assertSessionHasNoErrors();

    $fresh = $study->fresh();
    expect($fresh->amount)->toBe('200.00')
        ->and($fresh->family_size)->toBeNull()
        ->and($fresh->housing_type)->toBeNull()
        ->and($fresh->case_description)->toBeNull();
    saveDisbursed($importer, $file)->assertInvalid('file');
    expect(CaseStudy::query()->count())->toBe(1);
});
