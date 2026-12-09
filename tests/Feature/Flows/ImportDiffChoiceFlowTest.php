<?php

use App\Enums\Gender;
use App\Enums\HousingType;
use App\Enums\MaritalStatus;
use App\Models\CaseStudy;
use App\Models\DataReview;
use App\Models\Governorate;
use App\Models\MemberRequest;
use App\Models\Person;
use App\Models\User;
use App\Services\Governorate\Cases\GovernorateCaseColumns;
use App\Services\Import\CaseStudies\CaseImportColumns;
use App\Services\Lookups\LookupMapCache;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Support\CaseImportWorkbook as Book;
use Tests\Support\CaseStudyFormInput as Form;
use Tests\Support\FakeViteManifest;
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

it('walks the committee import from the check, through the choice per differing row, to the saved studies', function () {
    $user = Form::user(['case_studies.import', 'case_studies.view', 'persons.create', 'persons.update']);
    $ours = Person::factory()->create(['gender' => 'male', 'marital_status' => 'married', 'full_name' => 'اسم عندنا الأول']);
    $theirs = Person::factory()->create(['gender' => 'male', 'marital_status' => 'married', 'full_name' => 'اسم عندنا الثاني']);
    $skipped = Person::factory()->create(['gender' => 'male', 'marital_status' => 'married', 'full_name' => 'اسم عندنا الثالث']);
    $file = Book::upload([
        Book::row(Book::newPerson(['national_id' => $ours->national_id, 'full_name' => 'اسم الملف الأول'])),
        Book::row(Book::newPerson(['national_id' => $theirs->national_id, 'full_name' => 'اسم الملف الثاني'])),
        Book::row(Book::newPerson(['national_id' => $skipped->national_id, 'full_name' => 'اسم الملف الثالث'])),
        Book::row(Book::newPerson()),
    ]);
    $sender = ['sender_type' => 'other', 'sender_name' => 'جهة التدفق التجريبية'];
    $this->actingAs($user);

    $preview = $this->withHeader('Accept', 'application/json')->post(route('case-studies.import.preview'), ['file' => $file, ...$sender])
        ->assertOk()->assertJsonPath('diffs.counts.name', 3)->assertJsonPath('diffs.counts.missing', 1);
    $hash = $preview->json('file_sha256');

    // Saving without a choice for every differing row is refused and writes nothing.
    $this->post(route('case-studies.import.store'), ['file' => $file, 'file_sha256' => $hash, ...$sender, 'choices' => [2 => 'ours']])->assertInvalid('file');
    expect(CaseStudy::query()->count())->toBe(0);

    $this->post(route('case-studies.import.store'), ['file' => $file, 'file_sha256' => $hash, ...$sender, 'choices' => [2 => 'ours', 3 => 'file', 4 => 'skip', 5 => 'file']])
        ->assertSessionHasNoErrors()->assertRedirect(route('case-studies.import.create'));

    expect(CaseStudy::query()->count())->toBe(3)
        ->and($ours->fresh()->full_name)->toBe('اسم عندنا الأول')
        ->and($theirs->fresh()->full_name)->toBe('اسم الملف الثاني')
        ->and($skipped->fresh()->full_name)->toBe('اسم عندنا الثالث')
        ->and(CaseStudy::query()->where('person_id', $skipped->id)->exists())->toBeFalse();
});

it('walks the governorate import from the check, through the choices, to the accepted cases', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $account = User::factory()->governorateAccount()->create()->assignRole('governorate_staff');
    $ours = Person::factory()->create(['governorate_id' => $account->governorate_id, 'gender' => Gender::Male, 'marital_status' => MaritalStatus::Married]);
    $theirs = Person::factory()->create(['governorate_id' => $account->governorate_id, 'gender' => Gender::Male, 'marital_status' => MaritalStatus::Married]);
    $outside = Person::factory()->create(['governorate_id' => Governorate::factory(), 'gender' => Gender::Male, 'marital_status' => MaritalStatus::Married]);
    $header = array_values(array_intersect_key(CaseImportColumns::HEADERS, array_flip(GovernorateCaseColumns::KEYS)));
    $row = fn (Person $person, ?string $name): array => array_map(fn (string $key): mixed => [
        'national_id' => $person->national_id, 'full_name' => $name, 'family_size' => 4, 'housing_type' => HousingType::Owned->label(), 'case_description' => 'وصف حالة تجريبي',
    ][$key] ?? null, GovernorateCaseColumns::KEYS);
    $file = new UploadedFile(Book::write([$row($ours, 'اسم الملف الأول'), $row($theirs, 'اسم الملف الثاني'), $row($outside, null)], $header), 'cases.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    $this->actingAs($account);

    $preview = $this->withHeader('Accept', 'application/json')->post(route('governorate.cases.import.preview'), ['file' => $file])
        ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('diffs.counts.name', 2)->assertJsonPath('diffs.counts.missing', 1);
    $hash = $preview->json('file_sha256');

    $this->post(route('governorate.cases.import.store'), ['file' => $file, 'file_sha256' => $hash])->assertInvalid('file');
    expect(MemberRequest::query()->count())->toBe(0);

    $this->post(route('governorate.cases.import.store'), ['file' => $file, 'file_sha256' => $hash, 'choices' => [2 => 'ours', 3 => 'ours', 4 => 'skip']])
        ->assertSessionHasNoErrors()->assertRedirect(route('governorate.cases.import.create'));

    expect(MemberRequest::query()->count())->toBe(2)
        ->and($ours->fresh()->full_name)->toBe($ours->full_name)
        ->and($theirs->fresh()->full_name)->toBe($theirs->full_name)
        ->and(MemberRequest::query()->where('person_id', $theirs->id)->sole()->full_name)->toBe($theirs->full_name)
        ->and(DataReview::query()->count())->toBe(2)
        ->and(MemberRequest::query()->where('person_id', $outside->id)->exists())->toBeFalse();
});
