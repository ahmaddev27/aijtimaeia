<?php

use App\Enums\CaseStudyStatus;
use App\Enums\Gender;
use App\Enums\MaritalStatus;
use App\Enums\MemberRequestSource;
use App\Enums\MemberRequestStatus;
use App\Enums\PersonSource;
use App\Models\CaseStudy;
use App\Models\GovernorateLetter;
use App\Models\MemberRequest;
use App\Models\Person;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeNationalId;
use Tests\Support\FakeViteManifest;
use Tests\Support\GovernorateTestKit as Kit;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

it('walks a case added by the governorate from the registry to the letter, with no ticket', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $account = User::factory()->governorateAccount()->create()->assignRole('governorate_staff');
    $person = Person::factory()->create(['governorate_id' => $account->governorate_id, 'gender' => Gender::Male, 'marital_status' => MaritalStatus::Married]);
    $this->actingAs($account);

    // The ID fills the registry data back, then the account completes the case.
    $this->postJson(route('governorate.cases.lookup'), ['national_id' => $person->national_id])->assertOk()->assertJsonPath('full_name', $person->full_name);
    $this->post(route('governorate.cases.store'), [
        'national_id' => $person->national_id, 'family_size' => 4, 'housing_type' => 'owned', 'case_description' => 'وصف حالة تجريبي',
    ])->assertSessionHasNoErrors();

    $case = MemberRequest::query()->sole();
    expect($case->status)->toBe(MemberRequestStatus::Approved)
        ->and($case->source)->toBe(MemberRequestSource::Manual)
        ->and($case->ticket_id)->toBeNull();

    // The same member cannot be added twice while the case is open.
    $this->post(route('governorate.cases.store'), [
        'national_id' => $person->national_id, 'family_size' => 4, 'housing_type' => 'owned', 'case_description' => 'وصف حالة تجريبي',
    ])->assertSessionHasErrors('national_id');

    // It is picked for a letter like any accepted request.
    $this->get(route('governorate.letters.create'))->assertInertia(fn ($page) => $page->where('requests.total', 1));
    $this->post(route('governorate.letters.store'), Kit::letterInput([$case->id]))->assertSessionHasNoErrors();
    expect(GovernorateLetter::query()->count())->toBe(1)->and($case->fresh()->letter_id)->not->toBeNull();
});

it('walks someone from outside the structure from the form through the letter to the committee', function (bool $soundId) {
    $this->seed(RolesAndPermissionsSeeder::class);
    $account = User::factory()->governorateAccount()->create()->assignRole('governorate_staff');
    $id = FakeNationalId::withChecksum($soundId);
    $this->actingAs($account);

    $this->postJson(route('governorate.cases.lookup'), ['national_id' => $id])->assertOk()->assertJsonPath('outside', true);
    $this->post(route('governorate.cases.store'), [
        'national_id' => $id, 'full_name' => 'فلان الفلاني', 'gender' => 'male', 'marital_status' => 'married',
        'family_size' => 4, 'housing_type' => 'owned', 'case_description' => 'وصف حالة تجريبي',
    ])->assertSessionHasNoErrors();
    $case = MemberRequest::query()->sole();
    expect(CaseStudy::query()->count())->toBe(0);

    // The letter carries the case to the committee: a pending study of the new person, with the id as typed.
    $this->post(route('governorate.letters.store'), Kit::letterInput([$case->id]))->assertSessionHasNoErrors();
    $study = CaseStudy::query()->sole();
    expect($study->status)->toBe(CaseStudyStatus::Pending)
        ->and($study->person_id)->toBe(Person::query()->sole()->id)
        ->and($study->person_snapshot['national_id'])->toBe($id);
    $this->get(route('governorate.letters.show', GovernorateLetter::query()->sole()))->assertOk()->assertSee($id);
})->with(['a sound id' => true, 'an id that fails the check digit' => false]);

it('enters the same person every month, once, on one record that keeps the latest data', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-11-10 09:00:00');
    $account = User::factory()->governorateAccount()->create()->assignRole('governorate_staff');
    $form = [
        'national_id' => FakeNationalId::withChecksum(), 'full_name' => 'فلان الفلاني', 'gender' => 'male', 'marital_status' => 'single',
        'address' => 'عنوان أول', 'family_size' => 4, 'housing_type' => 'owned', 'case_description' => 'وصف حالة تجريبي',
    ];
    $this->actingAs($account)->post(route('governorate.cases.store'), $form)->assertSessionHasNoErrors();
    $this->post(route('governorate.letters.store'), Kit::letterInput([MemberRequest::query()->sole()->id]))->assertSessionHasNoErrors();

    // Sent already, and still this month: no second case.
    $this->post(route('governorate.cases.store'), $form)->assertSessionHasErrors('national_id');

    // Next month the form comes filled from the record, and the corrections go back to it.
    $this->travelTo('2026-12-01 09:00:00');
    $this->actingAs($account)->postJson(route('governorate.cases.lookup'), ['national_id' => $form['national_id']])
        ->assertOk()->assertJsonPath('outside', false)->assertJsonPath('address', 'عنوان أول');
    $this->post(route('governorate.cases.store'), [...$form, 'marital_status' => 'married', 'address' => 'عنوان جديد'])->assertSessionHasNoErrors();
    $second = MemberRequest::query()->latest('id')->firstOrFail();
    $this->post(route('governorate.letters.store'), Kit::letterInput([$second->id]))->assertSessionHasNoErrors();

    $person = Person::query()->sole();
    expect($person->source)->toBe(PersonSource::Social)
        ->and($person->marital_status)->toBe(MaritalStatus::Married)
        ->and($person->address)->toBe('عنوان جديد')
        ->and(CaseStudy::query()->where('person_id', $person->id)->count())->toBe(2);
});
