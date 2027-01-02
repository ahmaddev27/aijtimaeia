<?php

use App\Enums\Gender;
use App\Enums\HousingType;
use App\Enums\IdStatus;
use App\Enums\MaritalStatus;
use App\Enums\MemberRequestSource;
use App\Enums\MemberRequestStatus;
use App\Enums\PersonSource;
use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Models\GovernorateLetter;
use App\Models\MemberRequest;
use App\Models\Person;
use App\Models\User;
use App\Repositories\Contracts\MemberRequestRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\Support\FakeNationalId;
use Tests\Support\FakeViteManifest;
use Tests\Support\GovernorateTestKit as Kit;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    IntakeTestKit::useKey();
    FakeViteManifest::install();
});
afterEach(fn () => FakeViteManifest::remove());

/** @param  array<string, mixed>  $attributes */
function structurePerson(User $account, array $attributes = []): Person
{
    return Person::factory()->create([
        'governorate_id' => $account->governorate_id,
        'gender' => Gender::Male,
        'marital_status' => MaritalStatus::Married,
        ...$attributes,
    ]);
}

/**
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function caseForm(Person $person, array $extra = []): array
{
    return [
        'national_id' => $person->national_id,
        'family_size' => 5,
        'housing_type' => HousingType::Owned->value,
        'case_description' => 'وصف حالة تجريبي',
        ...$extra,
    ];
}

/**
 * What the form posts for someone the registry does not hold.
 *
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function outsideCaseForm(string $nationalId, array $extra = []): array
{
    return [
        'national_id' => $nationalId,
        'full_name' => 'فلان الفلاني',
        'gender' => Gender::Female->value,
        'marital_status' => MaritalStatus::Widowed->value,
        'family_size' => 3,
        'housing_type' => HousingType::Owned->value,
        'case_description' => 'وصف حالة تجريبي',
        ...$extra,
    ];
}

it('shows the registry data of a person of the own governorate', function () {
    $account = Kit::account();
    $person = structurePerson($account, ['address' => 'عنوان تجريبي']);

    $response = $this->actingAs($account)->postJson(route('governorate.cases.lookup'), ['national_id' => $person->national_id])
        ->assertOk()
        ->assertJsonPath('full_name', $person->full_name)
        ->assertJsonPath('address', 'عنوان تجريبي')
        ->assertJsonPath('gender', Gender::Male->value)
        ->assertJsonPath('marital_status', MaritalStatus::Married->value);

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('refuses an id held outside the governorate without a name, and a text that is not an id', function () {
    $account = Kit::account();
    $other = Person::factory()->create(['governorate_id' => Governorate::factory()]);
    $unplaced = Person::factory()->create(['governorate_id' => null]);
    $deleted = structurePerson($account);
    $deleted->delete();
    $this->actingAs($account);

    foreach ([$other, $unplaced, $deleted] as $holder) {
        $response = $this->postJson(route('governorate.cases.lookup'), ['national_id' => $holder->national_id])
            ->assertStatus(422)->assertJsonPath('errors.national_id.0', __('governorate_cases.errors.held_elsewhere'));
        expect($response->getContent())->not->toContain((string) json_encode($holder->full_name));
        $this->post(route('governorate.cases.store'), outsideCaseForm((string) $holder->national_id))->assertSessionHasErrors('national_id');
    }
    $this->postJson(route('governorate.cases.lookup'), ['national_id' => 'abc'])
        ->assertStatus(422)->assertJsonPath('errors.national_id.0', __('governorate_cases.errors.invalid_id'));

    expect(MemberRequest::query()->count())->toBe(0)
        ->and(Person::withTrashed()->count())->toBe(3);
});

it('tells the form that nobody in the structure holds the id, and stores nothing', function () {
    $this->actingAs(Kit::account());

    $this->postJson(route('governorate.cases.lookup'), ['national_id' => FakeNationalId::withChecksum()])
        ->assertOk()->assertExactJson(['outside' => true, 'unchecked_id' => false]);
    $this->postJson(route('governorate.cases.lookup'), ['national_id' => FakeNationalId::withChecksum(false)])
        ->assertOk()->assertExactJson(['outside' => true, 'unchecked_id' => true]);

    expect(Person::query()->count())->toBe(0);
});

it('adds someone from outside the structure to the governorate of the account together with the case', function () {
    $account = Kit::account();
    $id = FakeNationalId::withChecksum();

    $this->actingAs($account)->post(route('governorate.cases.store'), outsideCaseForm($id, [
        'birth_date' => '1980-05-01', 'address' => 'عنوان تجريبي', 'governorate_id' => 999, 'is_leadership' => true,
    ]))->assertSessionHasNoErrors()->assertRedirect();

    $person = Person::query()->where('national_id', $id)->sole();
    $case = MemberRequest::query()->sole();
    expect($person->source)->toBe(PersonSource::Social)
        ->and($person->governorate_id)->toBe($account->governorate_id)
        ->and($person->full_name)->toBe('فلان الفلاني')
        ->and($person->gender)->toBe(Gender::Female)
        ->and($person->is_leadership)->toBeFalse()
        ->and($person->created_by)->toBe($account->id)
        ->and($case->person_id)->toBe($person->id)
        ->and($case->status)->toBe(MemberRequestStatus::Approved)
        ->and($case->source)->toBe(MemberRequestSource::Manual)
        ->and($case->full_name)->toBe('فلان الفلاني')
        ->and($case->gender)->toBe(Gender::Female)
        ->and($case->marital_status)->toBe(MaritalStatus::Widowed)
        ->and($case->birth_date?->format('Y-m-d'))->toBe('1980-05-01')
        ->and($case->address)->toBe('عنوان تجريبي')
        ->and(Activity::query()->where('subject_type', Person::class)->where('subject_id', $person->id)->where('event', 'created')->count())->toBe(1);
});

it('takes its own person when another governorate holds the same failed id', function () {
    $account = Kit::account();
    $id = FakeNationalId::withChecksum(false);
    $failed = ['national_id' => null, 'national_id_raw' => $id, 'id_status' => IdStatus::InvalidChecksum];
    Person::factory()->create(['governorate_id' => Governorate::factory(), ...$failed]);
    $own = structurePerson($account, $failed);

    $this->actingAs($account)->post(route('governorate.cases.store'), outsideCaseForm($id))->assertSessionHasNoErrors();

    expect(MemberRequest::query()->sole()->person_id)->toBe($own->id)->and(Person::query()->count())->toBe(2);
});

it('asks for the name, gender and marital status of someone from outside the structure', function () {
    $this->actingAs(Kit::account())->post(route('governorate.cases.store'), outsideCaseForm(FakeNationalId::withChecksum(), [
        'full_name' => ' ', 'gender' => '', 'marital_status' => null,
    ]))->assertSessionHasErrors(['full_name', 'gender', 'marital_status']);

    expect(Person::query()->count())->toBe(0)->and(MemberRequest::query()->count())->toBe(0);
});

it('leaves no person behind when the typed phone is refused', function () {
    $this->actingAs(Kit::account())->post(route('governorate.cases.store'), outsideCaseForm(FakeNationalId::withChecksum(), ['phone_primary' => '12']))
        ->assertSessionHasErrors('phone_primary');

    expect(Person::query()->count())->toBe(0)->and(MemberRequest::query()->count())->toBe(0);
});

it('keeps an id that fails the check digit as typed, finds it the next time and shows it on the case', function () {
    $account = Kit::account();
    $id = FakeNationalId::withChecksum(false);

    $this->actingAs($account)->post(route('governorate.cases.store'), outsideCaseForm($id))->assertSessionHasNoErrors();
    $person = Person::query()->sole();
    expect($person->id_status)->toBe(IdStatus::InvalidChecksum)->and($person->national_id_raw)->toBe($id);

    $this->get(route('governorate.member-requests.show', MemberRequest::query()->sole()))
        ->assertInertia(fn (Assert $page) => $page->where('memberRequest.national_id', $id));
    $this->post(route('governorate.cases.store'), outsideCaseForm($id))
        ->assertSessionHasErrors(['national_id' => __('governorate_cases.errors.open_request')]);

    $this->flushSession();
    $this->actingAs(Kit::account())->postJson(route('governorate.cases.lookup'), ['national_id' => $id])
        ->assertStatus(422)->assertJsonPath('errors.national_id.0', __('governorate_cases.errors.held_elsewhere'));
    expect(Person::query()->count())->toBe(1);
});

it('leaves empty in the form what the registry lacks', function () {
    $account = Kit::account();
    $person = structurePerson($account, ['gender' => null]);

    $this->actingAs($account)->postJson(route('governorate.cases.lookup'), ['national_id' => $person->national_id])
        ->assertOk()->assertJsonPath('gender', null);
});

it('writes what the account corrected to the one record of the person, with an audit entry', function () {
    $account = Kit::account();
    $person = structurePerson($account, ['address' => 'عنوان قديم', 'birth_date' => '1980-05-01']);
    $corrected = FakeNationalId::withChecksum();

    $this->actingAs($account)->post(route('governorate.cases.store'), caseForm($person, [
        'full_name' => 'الاسم المصحَّح', 'corrected_national_id' => $corrected, 'gender' => 'male', 'marital_status' => 'widowed', 'address' => 'عنوان جديد', 'birth_date' => '',
    ]))->assertSessionHasNoErrors();

    $stored = $person->fresh();
    $case = MemberRequest::query()->sole();
    expect(Person::query()->count())->toBe(1)
        ->and($stored->marital_status)->toBe(MaritalStatus::Widowed)
        ->and($stored->address)->toBe('عنوان جديد')
        ->and($stored->full_name)->toBe('الاسم المصحَّح')
        ->and($stored->national_id)->toBe($corrected)
        ->and($case->full_name)->toBe('الاسم المصحَّح')
        ->and($stored->birth_date?->format('Y-m-d'))->toBe('1980-05-01')
        ->and($stored->source)->toBe($person->source)
        ->and($case->marital_status)->toBe(MaritalStatus::Widowed)
        ->and($case->address)->toBe('عنوان جديد')
        ->and(Activity::query()->where('subject_type', Person::class)->where('subject_id', $person->id)->where('event', 'updated')->count())->toBe(1);
});

it('refuses a corrected id that is wrong or held by someone else, and points at its own field', function () {
    $account = Kit::account();
    $person = structurePerson($account);
    $holder = Person::factory()->create(['governorate_id' => Governorate::factory()]);
    $this->actingAs($account);

    foreach ([FakeNationalId::withChecksum(false), $holder->national_id] as $id) {
        $this->post(route('governorate.cases.store'), caseForm($person, ['corrected_national_id' => $id]))
            ->assertSessionHasErrors('corrected_national_id')->assertSessionDoesntHaveErrors('national_id');
    }

    expect($person->fresh()->national_id)->toBe($person->national_id)->and(MemberRequest::query()->count())->toBe(0);
});

it('does not overwrite someone who was added while the form was typing them as new', function () {
    $account = Kit::account();
    $person = structurePerson($account);

    $this->actingAs($account)->post(route('governorate.cases.store'), outsideCaseForm((string) $person->national_id, ['outside' => true]))
        ->assertSessionHasErrors(['national_id' => __('governorate_cases.errors.added_meanwhile')]);

    expect($person->fresh()->full_name)->toBe($person->full_name)->and(MemberRequest::query()->count())->toBe(0);
});

it('does not add a person again when their id was corrected while the form was open', function () {
    $account = Kit::account();
    $person = structurePerson($account);
    $form = outsideCaseForm((string) $person->national_id, ['outside' => false]);
    $person->update(['national_id' => FakeNationalId::withChecksum()]);

    $this->actingAs($account)->post(route('governorate.cases.store'), $form)
        ->assertSessionHasErrors(['national_id' => __('governorate_cases.errors.changed_meanwhile')]);

    expect(Person::query()->count())->toBe(1)->and(MemberRequest::query()->count())->toBe(0);
});

it('leaves the record alone when a correction is refused', function () {
    $account = Kit::account();
    $person = structurePerson($account, ['address' => 'عنوان قديم']);

    $this->actingAs($account)->post(route('governorate.cases.store'), caseForm($person, ['address' => 'عنوان جديد', 'phone_primary' => '12']))
        ->assertSessionHasErrors('phone_primary');

    expect($person->fresh()->address)->toBe('عنوان قديم')->and(MemberRequest::query()->count())->toBe(0);
});

it('adds a person once a month: refused while a study of this month exists, allowed with one of last month', function () {
    $this->travelTo('2026-11-15 09:00:00');
    $account = Kit::account();
    $busy = structurePerson($account);
    $paid = structurePerson($account);
    $free = structurePerson($account);
    $rejected = structurePerson($account);
    CaseStudy::factory()->create(['person_id' => $busy->id, 'letter_date' => '2026-11-01']);
    CaseStudy::factory()->disbursed()->create(['person_id' => $paid->id, 'letter_date' => '2026-10-20']);
    CaseStudy::factory()->create(['person_id' => $free->id, 'letter_date' => '2026-10-31']);
    CaseStudy::factory()->rejected()->create(['person_id' => $rejected->id, 'letter_date' => '2026-11-01']);
    $message = __('case_study_create.errors.same_month', ['month' => 'نوفمبر 2026']);
    $this->actingAs($account);

    foreach ([$busy, $paid] as $person) {
        $this->postJson(route('governorate.cases.lookup'), ['national_id' => $person->national_id])
            ->assertStatus(422)->assertJsonPath('errors.national_id.0', $message);
        $this->post(route('governorate.cases.store'), caseForm($person))->assertSessionHasErrors(['national_id' => $message]);
    }
    foreach ([$free, $rejected] as $person) {
        $this->post(route('governorate.cases.store'), caseForm($person))->assertSessionHasNoErrors();
    }

    expect(MemberRequest::query()->count())->toBe(2);
});

it('saves a case accepted at once with no ticket, from the registry data, and audits it without personal data', function () {
    $account = Kit::account();
    $person = structurePerson($account, ['address' => 'عنوان تجريبي']);

    $this->actingAs($account)->post(route('governorate.cases.store'), caseForm($person, ['task_title' => 'مهمة تجريبية']))
        ->assertSessionHasNoErrors()->assertRedirect();

    $case = MemberRequest::query()->sole();
    expect($case->status)->toBe(MemberRequestStatus::Approved)
        ->and($case->source)->toBe(MemberRequestSource::Manual)
        ->and($case->ticket_id)->toBeNull()
        ->and($case->active_person_id)->toBeNull()
        ->and($case->governorate_id)->toBe($account->governorate_id)
        ->and($case->person_id)->toBe($person->id)
        ->and($case->full_name)->toBe($person->full_name)
        ->and($case->gender)->toBe(Gender::Male)
        ->and($case->address)->toBe('عنوان تجريبي')
        ->and($case->task_title)->toBe('مهمة تجريبية')
        ->and($case->reviewed_by)->toBe($account->id)
        ->and($case->letter_id)->toBeNull()
        ->and($case->search_name)->not->toBe('');

    $entry = Activity::query()->where('subject_type', MemberRequest::class)->where('subject_id', $case->id)->sole();
    $dump = json_encode($entry->properties);
    expect($entry->properties['source'])->toBe('manual')
        ->and($dump)->not->toContain($person->national_id)->not->toContain($person->full_name);
});

it('takes the person, the governorate and the status from the server and never from the request', function () {
    $account = Kit::account();
    $person = structurePerson($account);

    $this->actingAs($account)->post(route('governorate.cases.store'), caseForm($person, ['person_id' => 1, 'governorate_id' => 999, 'status' => 'pending']))
        ->assertSessionHasNoErrors();

    $case = MemberRequest::query()->sole();
    expect($case->full_name)->toBe($person->full_name)
        ->and($case->governorate_id)->toBe($account->governorate_id)
        ->and($case->status)->toBe(MemberRequestStatus::Approved);
});

it('refuses a person of another governorate and saves nothing', function () {
    $account = Kit::account();
    $other = Person::factory()->create(['governorate_id' => Governorate::factory(), 'gender' => Gender::Male, 'marital_status' => MaritalStatus::Single]);

    $this->actingAs($account)->post(route('governorate.cases.store'), caseForm($other))->assertSessionHasErrors('national_id');

    expect(MemberRequest::query()->count())->toBe(0);
});

it('does not add a person who already has an open request', function () {
    $account = Kit::account();
    $person = structurePerson($account);
    MemberRequest::factory()->create(['governorate_id' => $account->governorate_id, 'person_id' => $person->id, 'status' => MemberRequestStatus::Pending]);

    $this->actingAs($account)->post(route('governorate.cases.store'), caseForm($person))->assertSessionHasErrors('national_id');
    $this->postJson(route('governorate.cases.lookup'), ['national_id' => $person->national_id])
        ->assertStatus(422)->assertJsonPath('errors.national_id.0', __('governorate_cases.errors.open_request'));

    expect(MemberRequest::query()->count())->toBe(1);
});

it('does not add the same person twice while the first case is accepted and not sent', function () {
    $account = Kit::account();
    $person = structurePerson($account);

    $this->actingAs($account)->post(route('governorate.cases.store'), caseForm($person))->assertSessionHasNoErrors();
    $this->post(route('governorate.cases.store'), caseForm($person))->assertSessionHasErrors('national_id');

    expect(MemberRequest::query()->count())->toBe(1);
});

it('adds a person whose earlier request was rejected or already sent in a letter', function () {
    $account = Kit::account();
    $rejected = structurePerson($account);
    $sent = structurePerson($account);
    MemberRequest::factory()->create(['governorate_id' => $account->governorate_id, 'person_id' => $rejected->id, 'status' => MemberRequestStatus::Rejected]);
    MemberRequest::factory()->create([
        'governorate_id' => $account->governorate_id, 'person_id' => $sent->id, 'status' => MemberRequestStatus::Approved,
        'letter_id' => GovernorateLetter::factory()->create(['governorate_id' => $account->governorate_id])->id,
    ]);

    $this->actingAs($account)->post(route('governorate.cases.store'), caseForm($rejected))->assertSessionHasNoErrors();
    $this->post(route('governorate.cases.store'), caseForm($sent))->assertSessionHasNoErrors();

    expect(MemberRequest::query()->where('source', 'manual')->count())->toBe(2);
});

it('asks for the gender the registry lacks and keeps it on the record', function () {
    $account = Kit::account();
    $lacking = structurePerson($account, ['gender' => null]);

    $this->actingAs($account)->post(route('governorate.cases.store'), caseForm($lacking))->assertSessionHasErrors('gender');
    $this->post(route('governorate.cases.store'), caseForm($lacking, ['gender' => 'female']))->assertSessionHasNoErrors();

    expect(MemberRequest::query()->where('person_id', $lacking->id)->value('gender'))->toBe(Gender::Female)
        ->and($lacking->fresh()->gender)->toBe(Gender::Female);
});

it('validates the case fields like the public form', function () {
    $account = Kit::account();
    $person = structurePerson($account);

    $this->actingAs($account)->post(route('governorate.cases.store'), [...caseForm($person), 'family_size' => 0, 'housing_type' => HousingType::Rented->value])
        ->assertSessionHasErrors(['family_size', 'rent_amount', 'rent_currency']);
    $this->post(route('governorate.cases.store'), ['national_id' => $person->national_id])
        ->assertSessionHasErrors(['family_size', 'housing_type', 'case_description']);
});

it('leaves the task empty when neither the form nor the registry has one', function () {
    $account = Kit::account();
    $person = structurePerson($account);

    $this->actingAs($account)->post(route('governorate.cases.store'), caseForm($person))->assertSessionHasNoErrors();

    expect(MemberRequest::query()->sole()->task_title)->toBeNull();
});

it('lists the added case with the other accepted requests, ready for a new letter', function () {
    $account = Kit::account();
    $person = structurePerson($account);

    $this->actingAs($account)->post(route('governorate.cases.store'), caseForm($person))->assertSessionHasNoErrors();
    $case = MemberRequest::query()->sole();

    $this->get(route('governorate.member-requests.index', ['status' => 'approved']))
        ->assertInertia(fn (Assert $page) => $page->where('requests.total', 1)->where('requests.data.0.source', 'manual')->where('requests.data.0.source_label', MemberRequestSource::Manual->label()));
    $this->get(route('governorate.letters.create'))->assertInertia(fn (Assert $page) => $page->where('requests.total', 1)->where('requests.data.0.id', $case->id));
    $this->get(route('governorate.member-requests.show', $case))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('memberRequest.national_id', $person->national_id)->where('memberRequest.can_decide', false));
});

it('keeps a case of one governorate out of every page of another', function () {
    $mine = Kit::account();
    $theirs = Kit::account();
    $person = structurePerson($theirs);
    $this->actingAs($theirs)->post(route('governorate.cases.store'), caseForm($person))->assertSessionHasNoErrors();
    $case = MemberRequest::query()->sole();

    $this->flushSession();
    $this->actingAs($mine)->get(route('governorate.member-requests.index'))->assertInertia(fn (Assert $page) => $page->where('requests.total', 0));
    $this->get(route('governorate.member-requests.show', $case))->assertNotFound();
    $this->get(route('governorate.letters.create'))->assertInertia(fn (Assert $page) => $page->where('requests.total', 0));
    $this->post(route('governorate.letters.store'), Kit::letterInput([$case->id]))->assertSessionHasErrors('request_ids');
    $this->post(route('governorate.cases.store'), caseForm($person))->assertSessionHasErrors('national_id');
});

it('does not count a case the governorate added as the one link request of the member', function () {
    $account = Kit::account();
    $person = structurePerson($account);
    $this->actingAs($account)->post(route('governorate.cases.store'), caseForm($person))->assertSessionHasNoErrors();
    $repository = app(MemberRequestRepository::class);

    expect($repository->existsForPerson($person->id))->toBeFalse();

    MemberRequest::factory()->create(['governorate_id' => $account->governorate_id, 'person_id' => $person->id, 'status' => MemberRequestStatus::Rejected]);

    expect($repository->existsForPerson($person->id))->toBeTrue();
});

it('answers 403 to every add route without the add permission', function () {
    $account = Kit::account();
    Role::findByName('governorate_staff')->revokePermissionTo('member_requests.add');
    $this->actingAs($account);

    $this->get(route('governorate.cases.create'))->assertForbidden();
    $this->postJson(route('governorate.cases.lookup'), ['national_id' => '1'])->assertForbidden();
    $this->post(route('governorate.cases.store'), [])->assertForbidden();
});

it('answers 403 to a main panel user, even one holding the add permission', function () {
    $user = Kit::manager(['member_requests.add']);
    $this->actingAs($user);

    $this->get(route('governorate.cases.create'))->assertForbidden();
    $this->post(route('governorate.cases.store'), [])->assertForbidden();
});

it('gives the add page to an account with the permission', function () {
    $this->actingAs(Kit::account())->get(route('governorate.cases.create'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('governorate/cases/create')->has('housing_types')->has('currencies')->has('genders')->has('marital_statuses'));
});
