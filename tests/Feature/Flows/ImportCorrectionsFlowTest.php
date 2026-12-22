<?php

use App\Enums\AuditEvent;
use App\Enums\Gender;
use App\Enums\HousingType;
use App\Enums\MaritalStatus;
use App\Models\CaseStudy;
use App\Models\MemberRequest;
use App\Models\Person;
use App\Services\Governorate\Cases\GovernorateCaseColumns;
use App\Services\Import\CaseStudies\CaseImportColumns;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CaseImportWorkbook as Book;
use Tests\Support\CaseStudyFormInput as Form;
use Tests\Support\FakeViteManifest;
use Tests\Support\GovernorateTestKit as Kit;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    IntakeTestKit::useKey();
    FakeViteManifest::install();
    app(LookupMapCache::class)->forgetAll();
});
afterEach(function () {
    FakeViteManifest::remove();
    Book::cleanup();
});

it('walks the case-study import from a failed check to the fix on the page and the save', function () {
    $user = Form::user(['case_studies.import', 'case_studies.view', 'persons.create']);
    $file = Book::upload([
        Book::row(Book::newPerson()),
        Book::row(Book::newPerson(['governorate' => 'محافظة غير موجودة', 'gender' => 'غير معروف'])),
    ]);

    // The page offers the lists the fields use; the first check fails and names the two cells.
    $this->actingAs($user)->get(route('case-studies.import.create'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('allowed.governorate')->has('allowed.gender'));
    $first = $this->withHeader('Accept', 'application/json')->post(route('case-studies.import.preview'), Book::checkFields($file))
        ->assertOk()->assertJsonPath('ok', false);

    expect(collect($first->json('errors'))->pluck('key')->sort()->values()->all())->toBe(['gender', 'governorate']);

    // One cell is fixed and the check is made again: the other still blocks, and the fixed cell stays listed.
    $partial = [3 => ['governorate' => Book::GOVERNORATE]];
    $second = $this->post(route('case-studies.import.preview'), Book::checkFields($file, corrections: $partial))
        ->assertOk()->assertJsonPath('ok', false);

    expect(collect($second->json('errors'))->pluck('key')->all())->toBe(['gender'])
        ->and($second->json('corrected.0.key'))->toBe('governorate');

    // Both are fixed: the check passes and the save carries the corrections and the token of that check.
    $fixes = [3 => ['governorate' => Book::GOVERNORATE, 'gender' => 'أنثى']];
    $third = $this->post(route('case-studies.import.preview'), Book::checkFields($file, corrections: $fixes))
        ->assertOk()->assertJsonPath('ok', true);

    $this->post(route('case-studies.import.store'), Book::storeFields($file, hash: $third->json('file_sha256'), corrections: $fixes))
        ->assertSessionHasNoErrors()->assertRedirect(route('case-studies.import.create'));

    $fixed = Person::query()->where('gender', Gender::Female->value)->sole();
    $entry = Activity::query()->where('event', AuditEvent::Imported->value)->sole();
    expect(CaseStudy::query()->count())->toBe(2)
        ->and($fixed->governorate_id)->toBe(Book::governorate()->id)
        ->and($entry->properties['corrected_cells'])->toBe(2)
        ->and($entry->properties['corrected_rows'])->toBe(1);
});

it('walks the governorate import from a failed check to the fix on the page and the save', function () {
    $account = Kit::account();
    $person = Person::factory()->create(['governorate_id' => $account->governorate_id, 'gender' => Gender::Male, 'marital_status' => MaritalStatus::Married]);
    $cells = ['national_id' => $person->national_id, 'family_size' => 5, 'housing_type' => 'سكن غير معروف', 'case_description' => 'وصف حالة تجريبي'];
    $header = array_values(array_intersect_key(CaseImportColumns::HEADERS, array_flip(GovernorateCaseColumns::KEYS)));
    $row = array_map(fn (string $key): mixed => $cells[$key] ?? null, GovernorateCaseColumns::KEYS);
    $file = new UploadedFile(Book::write([$row], $header), 'cases.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    $hash = (string) hash_file('sha256', $file->getRealPath());
    $fix = [2 => ['housing_type' => HousingType::Owned->label()]];

    $this->actingAs($account)->get(route('governorate.cases.import.create'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('allowed.housing_type'));
    $this->withHeader('Accept', 'application/json')->post(route('governorate.cases.import.preview'), ['file' => $file])
        ->assertOk()->assertJsonPath('ok', false)->assertJsonPath('errors.0.key', 'housing_type');
    $this->post(route('governorate.cases.import.preview'), ['file' => $file, 'corrections' => json_encode($fix, JSON_UNESCAPED_UNICODE)])
        ->assertOk()->assertJsonPath('ok', true);

    $this->post(route('governorate.cases.import.store'), ['file' => $file, 'file_sha256' => $hash, 'corrections' => json_encode($fix, JSON_UNESCAPED_UNICODE)])
        ->assertSessionHasNoErrors()->assertRedirect(route('governorate.cases.import.create'));

    expect(MemberRequest::query()->sole()->housing_type)->toBe(HousingType::Owned);
});
