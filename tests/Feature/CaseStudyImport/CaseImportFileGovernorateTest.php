<?php

use App\Enums\AuditEvent;
use App\Enums\CaseImportType;
use App\Enums\Currency;
use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Models\Person;
use App\Models\Region;
use App\Models\Sector;
use App\Models\User;
use App\Services\Budgets\BudgetMonth;
use App\Services\Budgets\BudgetPeriod;
use App\Services\Budgets\BudgetReportService;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\BudgetTestKit as Kit;
use Tests\Support\CaseImportWorkbook as Book;
use Tests\Support\CaseStudyFormInput as Form;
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

function fgUser(): User
{
    return Form::user(['case_studies.import', 'case_studies.view', 'persons.create', 'persons.update', 'disbursements.approve']);
}

/** @return array{old: Governorate, file: Governorate, person: Person, sector: Sector, region: Region} a person with a full place in the old governorate */
function fgWorld(): array
{
    $old = Governorate::factory()->create(['name' => 'محافظة الجبل']);
    $file = Governorate::factory()->create(['name' => 'محافظة الوادي']);
    $sector = Sector::factory()->create(['governorate_id' => $old->id]);
    $region = Region::factory()->create(['sector_id' => $sector->id]);
    app(LookupMapCache::class)->forgetAll();
    $person = Person::factory()->create([
        'gender' => 'male', 'marital_status' => 'married', 'full_name' => 'اسم مسجل في السجل',
        'governorate_id' => $old->id, 'sector_id' => $sector->id, 'region_id' => $region->id,
    ]);

    return compact('old', 'file', 'person', 'sector', 'region');
}

function fgFile(Person $person, Governorate $governorate, array $extra = [], bool $disbursed = false): UploadedFile
{
    $values = ['national_id' => $person->national_id, 'full_name' => 'اسم جديد من الملف', 'governorate' => $governorate->name, ...$extra];

    return Book::upload([Book::row($disbursed ? Book::disbursedPerson($values) : Book::newPerson($values))]);
}

function fgSave(User $user, UploadedFile $file, string $choice, CaseImportType $type = CaseImportType::Pending): TestResponse
{
    return test()->actingAs($user)->post(route('case-studies.import.store'), [
        ...Book::storeFields($file, $type, $type === CaseImportType::Disbursed ? '2026-02-10' : null),
        'choices' => [2 => $choice],
    ]);
}

it('offers the file for a governorate difference and marks that the study alone takes it', function () {
    $w = fgWorld();
    $file = fgFile($w['person'], $w['file']);

    $row = test()->actingAs(fgUser())->withHeader('Accept', 'application/json')
        ->post(route('case-studies.import.preview'), Book::checkFields($file))
        ->assertOk()->assertJsonPath('ok', true)->json('diffs.rows.0');

    expect($row['allowed'])->toBe(['ours', 'file', 'skip'])
        ->and($row['study_governorate_only'])->toBeTrue()
        ->and(array_column($row['fields'], 'label'))->toContain('المحافظة', 'الاسم الرباعي');
});

it('puts the study on the file governorate, keeps the person place and takes the other fields from the file', function () {
    $w = fgWorld();

    fgSave(fgUser(), fgFile($w['person'], $w['file']), 'file')->assertSessionHasNoErrors();

    $person = $w['person']->fresh();
    $study = CaseStudy::query()->sole();
    expect($person->governorate_id)->toBe($w['old']->id)
        ->and($person->sector_id)->toBe($w['sector']->id)
        ->and($person->region_id)->toBe($w['region']->id)
        ->and($person->full_name)->toBe('اسم جديد من الملف')
        ->and($study->governorate_id)->toBe($w['file']->id)
        ->and($study->person_snapshot['governorate'])->toBe($w['file']->name)
        ->and($study->person_snapshot['sector'])->toBeNull()
        ->and($study->person_snapshot['full_name'])->toBe('اسم جديد من الملف');
});

it('counts the amount of a disbursed study under the file governorate in the month budget', function () {
    $w = fgWorld();

    fgSave(fgUser(), fgFile($w['person'], $w['file'], disbursed: true), 'file', CaseImportType::Disbursed)->assertSessionHasNoErrors();
    Cache::flush();

    $report = app(BudgetReportService::class)->report(new BudgetPeriod(new BudgetMonth(2026, 2), Currency::Ils));
    $spent = fn (Governorate $governorate): string => collect($report['rows'])->firstWhere('key', Kit::governorateLine($governorate->id)->key())['spent'] ?? '0.00';
    $study = CaseStudy::query()->sole();

    expect($study->governorate_id)->toBe($w['file']->id)
        ->and($study->budget_governorate_id)->toBeNull()
        ->and($spent($w['file']))->toBe('150.00')
        ->and($spent($w['old']))->toBe('0.00');
});

it('keeps the study on the person governorate when ours is chosen', function () {
    $w = fgWorld();

    fgSave(fgUser(), fgFile($w['person'], $w['file']), 'ours')->assertSessionHasNoErrors();

    expect(CaseStudy::query()->sole()->governorate_id)->toBe($w['old']->id)
        ->and($w['person']->fresh()->full_name)->toBe('اسم مسجل في السجل');
});

it('still updates the person place when the place of the file is consistent', function () {
    $w = fgWorld();
    $w['person']->update(['region_id' => null]);
    $sector = Sector::factory()->create(['governorate_id' => $w['file']->id]);
    app(LookupMapCache::class)->forgetAll();
    $file = fgFile($w['person'], $w['file'], ['sector' => $sector->name]);

    fgSave(fgUser(), $file, 'file')->assertSessionHasNoErrors();

    $person = $w['person']->fresh();
    expect($person->governorate_id)->toBe($w['file']->id)
        ->and($person->sector_id)->toBe($sector->id)
        ->and(CaseStudy::query()->sole()->governorate_id)->toBe($w['file']->id);
});

it('records only a count of the studies that took the file governorate in the audit', function () {
    $w = fgWorld();

    fgSave(fgUser(), fgFile($w['person'], $w['file']), 'file')->assertSessionHasNoErrors();

    $entry = Activity::query()->where('event', AuditEvent::Imported->value)->sole();
    expect($entry->properties['study_governorate_from_file'])->toBe(1)
        ->and(json_encode($entry->properties))->not->toContain($w['person']->national_id);
});

it('does not offer the file to a user who may not update people', function () {
    $w = fgWorld();
    $user = Form::user(['case_studies.import', 'case_studies.view', 'persons.create']);

    $allowed = test()->actingAs($user)->withHeader('Accept', 'application/json')
        ->post(route('case-studies.import.preview'), Book::checkFields(fgFile($w['person'], $w['file'])))
        ->assertOk()->json('diffs.rows.0.allowed');

    expect($allowed)->toBe(['ours', 'skip']);
    fgSave($user, fgFile($w['person'], $w['file']), 'file')->assertInvalid('file');
});
