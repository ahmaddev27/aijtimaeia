<?php

use App\Enums\Gender;
use App\Enums\HousingType;
use App\Enums\MaritalStatus;
use App\Enums\MemberRequestSource;
use App\Enums\MemberRequestStatus;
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

it('shows the registry data of a person of the own governorate', function () {
    $account = Kit::account();
    $person = structurePerson($account, ['address' => 'عنوان تجريبي']);

    $response = $this->actingAs($account)->postJson(route('governorate.cases.lookup'), ['national_id' => $person->national_id])
        ->assertOk()
        ->assertJsonPath('full_name', $person->full_name)
        ->assertJsonPath('address', 'عنوان تجريبي')
        ->assertJsonPath('missing', []);

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('answers an unknown id and an id of another governorate with the same clear message', function () {
    $account = Kit::account();
    $other = Person::factory()->create(['governorate_id' => Governorate::factory()]);
    $message = __('governorate_cases.errors.not_in_governorate');

    $this->actingAs($account)->postJson(route('governorate.cases.lookup'), ['national_id' => $other->national_id])
        ->assertStatus(422)->assertJsonPath('errors.national_id.0', $message);
    $this->postJson(route('governorate.cases.lookup'), ['national_id' => Person::factory()->make()->national_id])
        ->assertStatus(422)->assertJsonPath('errors.national_id.0', $message);
    $this->postJson(route('governorate.cases.lookup'), ['national_id' => 'abc'])
        ->assertStatus(422)->assertJsonPath('errors.national_id.0', $message);
});

it('asks only for the gender and marital status the registry lacks', function () {
    $account = Kit::account();
    $person = structurePerson($account, ['gender' => null]);

    $this->actingAs($account)->postJson(route('governorate.cases.lookup'), ['national_id' => $person->national_id])
        ->assertOk()->assertJsonPath('missing', ['gender']);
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

it('takes the person from the registry and never from the request', function () {
    $account = Kit::account();
    $person = structurePerson($account);

    $this->actingAs($account)->post(route('governorate.cases.store'), caseForm($person, ['full_name' => 'اسم آخر', 'person_id' => 1, 'governorate_id' => 999, 'status' => 'pending']))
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

it('asks for the gender the registry lacks and keeps the registry value when it has one', function () {
    $account = Kit::account();
    $lacking = structurePerson($account, ['gender' => null]);
    $having = structurePerson($account);

    $this->actingAs($account)->post(route('governorate.cases.store'), caseForm($lacking))->assertSessionHasErrors('gender');
    $this->post(route('governorate.cases.store'), caseForm($lacking, ['gender' => 'female']))->assertSessionHasNoErrors();
    $this->post(route('governorate.cases.store'), caseForm($having, ['gender' => 'female']))->assertSessionHasNoErrors();

    expect(MemberRequest::query()->where('person_id', $lacking->id)->value('gender'))->toBe(Gender::Female)
        ->and(MemberRequest::query()->where('person_id', $having->id)->value('gender'))->toBe(Gender::Male);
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
    $this->post(route('governorate.letters.store'), ['request_ids' => [$case->id]])->assertSessionHasErrors('request_ids');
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
