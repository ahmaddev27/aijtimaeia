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

it('walks the case-study import from a failed check to leaving the row out and the save', function () {
    $user = Form::user(['case_studies.import', 'case_studies.view', 'persons.create']);
    $file = Book::upload([
        Book::row(Book::newPerson()),
        Book::row(Book::newPerson(['governorate' => 'محافظة غير موجودة'])),
        Book::row(Book::newPerson()),
    ]);

    // The first check names the failing row.
    $first = $this->actingAs($user)->withHeader('Accept', 'application/json')->post(route('case-studies.import.preview'), Book::checkFields($file))
        ->assertOk()->assertJsonPath('ok', false);

    expect(collect($first->json('errors'))->pluck('row')->unique()->values()->all())->toBe([3]);

    // The row is left out and the check is made again: the file passes with the two rows that are left.
    $second = $this->post(route('case-studies.import.preview'), Book::checkFields($file, excluded: [3]))
        ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('summary.rows', 2);

    // The save carries the file hash and the token the check handed back, which covers the excluded rows.
    $save = [...Book::checkFields($file, excluded: [3]), 'file_sha256' => $second->json('file_sha256'), 'import_token' => $second->json('import_token')];
    $this->post(route('case-studies.import.store'), $save)
        ->assertSessionHasNoErrors()->assertRedirect(route('case-studies.import.create'));
    $this->get(route('case-studies.import.create'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('result.count', 2)->where('result.excluded', [3]));

    $entry = Activity::query()->where('event', AuditEvent::Imported->value)->sole();
    expect(CaseStudy::query()->count())->toBe(2)
        ->and(Person::query()->count())->toBe(2)
        ->and($entry->properties['excluded_rows'])->toBe(1)
        ->and($entry->properties['excluded_row_numbers'])->toBe([3]);
});

it('walks the governorate import from a failed check to leaving the row out and the save', function () {
    $account = Kit::account();
    $person = Person::factory()->create(['governorate_id' => $account->governorate_id, 'gender' => Gender::Male, 'marital_status' => MaritalStatus::Married]);
    $row = fn (array $cells): array => array_map(fn (string $key): mixed => $cells[$key] ?? null, GovernorateCaseColumns::KEYS);
    $header = array_values(array_intersect_key(CaseImportColumns::HEADERS, array_flip(GovernorateCaseColumns::KEYS)));
    $good = ['national_id' => $person->national_id, 'family_size' => 5, 'housing_type' => HousingType::Owned->label(), 'case_description' => 'وصف حالة تجريبي'];
    $file = new UploadedFile(Book::write([$row($good), $row([...$good, 'family_size' => 0])], $header), 'cases.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    $hash = (string) hash_file('sha256', $file->getRealPath());

    $this->actingAs($account)->withHeader('Accept', 'application/json')->post(route('governorate.cases.import.preview'), ['file' => $file])
        ->assertOk()->assertJsonPath('ok', false);
    $this->post(route('governorate.cases.import.preview'), ['file' => $file, 'excluded_rows' => '[3]'])
        ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('excluded', [3]);

    $this->post(route('governorate.cases.import.store'), ['file' => $file, 'file_sha256' => $hash, 'excluded_rows' => '[3]'])
        ->assertSessionHasNoErrors()->assertRedirect(route('governorate.cases.import.create'));
    $this->get(route('governorate.cases.import.create'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('result.count', 1)->where('result.excluded', [3]));

    expect(MemberRequest::query()->count())->toBe(1);
});
