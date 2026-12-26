<?php

use App\Enums\AuditLogName;
use App\Enums\CaseStudySenderType;
use App\Models\CaseStudy;
use App\Models\Committee;
use App\Models\Person;
use App\Models\User;
use App\Services\CaseStudies\CaseStudyLetterService;
use App\Services\CaseStudies\CaseStudySenderService;
use App\Services\Lookups\LookupMapCache;
use App\Services\Pdf\CaseStudyLetterRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\CaseStudyFormInput as Form;
use Tests\Support\EditStudyKit as Edit;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => app(LookupMapCache::class)->forgetAll());

function senderCommittee(string $name = 'لجنة المرسل التجريبية', bool $active = true): Committee
{
    return Committee::factory()->create(['name' => $name, 'name_normalized' => $name, 'is_active' => $active]);
}

function senderWriter(): User
{
    return Form::user(['case_studies.view', 'case_studies.create', 'case_studies.update', 'case_studies.print', 'case_studies.export']);
}

/** A person with no gender or marital status, so the plain create button may fill them (FilledFieldGuard). */
function senderPerson(): Person
{
    return Person::factory()->create(['gender' => null, 'marital_status' => null]);
}

/** @return array<string, mixed> */
function senderBody(Person $person, array $sender): array
{
    return Form::body($person->id, ['full_name' => $person->full_name], ['sender_type' => null, 'sender_name' => null, ...$sender]);
}

it('stores the committee and copies its name as the sender', function () {
    $committee = senderCommittee();
    $person = senderPerson();

    $this->actingAs(senderWriter())
        ->post(route('case-studies.store'), senderBody($person, ['sender_type' => 'committee', 'sender_committee_id' => $committee->id]))
        ->assertSessionHasNoErrors();

    $study = CaseStudy::query()->firstOrFail();
    expect($study->sender_type)->toBe(CaseStudySenderType::Committee)
        ->and($study->sender_committee_id)->toBe($committee->id)
        ->and($study->sender_name)->toBe('لجنة المرسل التجريبية');

    $entry = Activity::query()->where('log_name', AuditLogName::CaseStudy->value)->latest('id')->firstOrFail();
    expect($entry->attribute_changes['attributes'])->toMatchArray(['sender_type' => 'committee', 'sender_name' => 'لجنة المرسل التجريبية']);
});

it('stores a typed sender for other, trimmed, with no committee', function () {
    $person = senderPerson();

    $this->actingAs(senderWriter())
        ->post(route('case-studies.store'), senderBody($person, ['sender_type' => 'other', 'sender_name' => '  جهة خارجية تجريبية  ']))
        ->assertSessionHasNoErrors();

    $study = CaseStudy::query()->firstOrFail();
    expect($study->sender_type)->toBe(CaseStudySenderType::Other)
        ->and($study->sender_committee_id)->toBeNull()
        ->and($study->sender_name)->toBe('جهة خارجية تجريبية');
});

it('refuses a missing, unknown or inactive committee, and other without a name, with Arabic messages', function (array $sender, string $field, string $message) {
    $inactive = senderCommittee('لجنة معطلة تجريبية', false);
    $person = senderPerson();
    $sender = array_map(fn ($value) => $value === 'INACTIVE' ? $inactive->id : $value, $sender);

    $response = $this->actingAs(senderWriter())->postJson(route('case-studies.store'), senderBody($person, $sender))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect($response->json("errors.{$field}.0"))->toBe($message)
        ->and(CaseStudy::query()->count())->toBe(0);
})->with([
    'no sender' => [[], 'sender_type', 'حقل الجهة المرسلة مطلوب.'],
    'unknown committee' => [['sender_type' => 'committee', 'sender_committee_id' => 999], 'sender_committee_id', 'اللجنة المختارة غير موجودة أو غير مفعّلة.'],
    'inactive committee' => [['sender_type' => 'committee', 'sender_committee_id' => 'INACTIVE'], 'sender_committee_id', 'اللجنة المختارة غير موجودة أو غير مفعّلة.'],
    'committee without id' => [['sender_type' => 'committee'], 'sender_committee_id', 'اختر اللجنة المرسلة.'],
    'other without name' => [['sender_type' => 'other', 'sender_name' => '   '], 'sender_name', 'اكتب اسم الجهة المرسلة.'],
    'name with a newline' => [['sender_type' => 'other', 'sender_name' => "جهة\nثانية"], 'sender_name', 'اسم الجهة يجب أن يكون نصاً في سطر واحد بلا الرمزين < >.'],
    'name too long' => [['sender_type' => 'other', 'sender_name' => str_repeat('ب', 151)], 'sender_name', 'يجب ألا يتجاوز عدد أحرف حقل اسم الجهة 150.'],
]);

it('keeps a committee rename from changing the stored sender', function () {
    $committee = senderCommittee();
    $study = CaseStudy::factory()->create(['sender_type' => 'committee', 'sender_committee_id' => $committee->id, 'sender_name' => $committee->name]);

    $committee->update(['name' => 'اسم جديد للجنة', 'name_normalized' => 'اسم جديد للجنة']);
    app(LookupMapCache::class)->forgetAll();

    expect($study->fresh()->sender_name)->toBe('لجنة المرسل التجريبية');

    $this->actingAs(senderWriter())->put(route('case-studies.update', $study), [
        ...Form::body(null, [], ['sender_type' => 'committee', 'sender_committee_id' => $committee->id, 'sender_name' => null]),
    ])->assertSessionHasNoErrors();

    expect($study->fresh()->sender_name)->toBe('لجنة المرسل التجريبية');
});

it('edits the sender and audits the old and new values', function () {
    $committee = senderCommittee();
    $study = CaseStudy::factory()->create(['sender_type' => 'committee', 'sender_committee_id' => $committee->id, 'sender_name' => $committee->name]);

    $this->actingAs(senderWriter())->put(route('case-studies.update', $study), [
        'family_size' => '5', 'housing_type' => 'owned', 'case_description' => 'وصف الحالة',
        'sender_type' => 'other', 'sender_name' => 'جهة أخرى تجريبية',
    ])->assertSessionHasNoErrors();

    $fresh = $study->fresh();
    expect($fresh->sender_type)->toBe(CaseStudySenderType::Other)
        ->and($fresh->sender_committee_id)->toBeNull()
        ->and($fresh->sender_name)->toBe('جهة أخرى تجريبية');

    $entry = Activity::query()->where('log_name', AuditLogName::CaseStudy->value)->latest('id')->firstOrFail();
    expect($entry->attribute_changes['old'])->toMatchArray(['sender_type' => 'committee', 'sender_name' => 'لجنة المرسل التجريبية'])
        ->and($entry->attribute_changes['attributes'])->toMatchArray(['sender_type' => 'other', 'sender_name' => 'جهة أخرى تجريبية']);
});

it('offers active committees to the create and edit forms', function () {
    senderCommittee('لجنة فعالة تجريبية');
    senderCommittee('لجنة معطلة تجريبية', false);
    $study = CaseStudy::factory()->create();

    $this->actingAs(senderWriter())->get(route('case-studies.create'))
        ->assertInertia(fn (Assert $page) => $page->has('options.committees', 1)->where('options.committees.0.name', 'لجنة فعالة تجريبية'));
    $this->get(route('case-studies.edit', $study))
        ->assertInertia(fn (Assert $page) => $page->has('options.committees', 1)->where('study.values.sender_type', ''));
});

it('leaves the sender out of the printed letter (owner decision, 2026-12-08)', function () {
    $study = CaseStudy::factory()->create(['sender_type' => 'other', 'sender_name' => 'جهة الكتاب التجريبية']);
    $html = app(CaseStudyLetterRenderer::class)->html(app(CaseStudyLetterService::class)->data($study));

    expect($html)->not->toContain('جهة الكتاب التجريبية')
        ->and($html)->not->toContain('<div class="subject">من :')
        ->and($html)->toContain('الموضوع : دراسة حالة');
});

it('shows the sender on the study page and lists nothing for old studies', function () {
    $study = CaseStudy::factory()->create(['sender_type' => 'other', 'sender_name' => 'جهة العرض التجريبية']);
    $old = CaseStudy::factory()->create();

    $this->actingAs(senderWriter())->get(route('case-studies.show', $study))
        ->assertInertia(fn (Assert $page) => $page->where('study.sender', 'جهة العرض التجريبية'));
    $this->get(route('case-studies.show', $old))->assertInertia(fn (Assert $page) => $page->where('study.sender', null));
});

it('filters the list by a committee or by other, and exports the sender column', function () {
    $committee = senderCommittee();
    $byCommittee = CaseStudy::factory()->create(['sender_type' => 'committee', 'sender_committee_id' => $committee->id, 'sender_name' => $committee->name]);
    $byOther = CaseStudy::factory()->create(['sender_type' => 'other', 'sender_name' => 'جهة التصفية التجريبية']);
    CaseStudy::factory()->create();
    $user = senderWriter();

    $this->actingAs($user)->get(route('case-studies.index', ['sender' => (string) $committee->id]))
        ->assertInertia(fn (Assert $page) => $page->has('studies.data', 1)->where('studies.data.0.id', $byCommittee->id)->where('filters.sender', $committee->id));
    $this->get(route('case-studies.index', ['sender' => 'other']))
        ->assertInertia(fn (Assert $page) => $page->has('studies.data', 1)->where('studies.data.0.id', $byOther->id)->where('studies.data.0.sender', 'جهة التصفية التجريبية'));
    $this->getJson(route('case-studies.index', ['sender' => 'anything']))->assertUnprocessable()->assertJsonValidationErrors('sender');
});

it('keeps the 403 of the create and edit routes for a user without the permission', function () {
    $study = CaseStudy::factory()->create();
    $user = Form::user(['case_studies.view']);

    $this->actingAs($user)->get(route('case-studies.create'))->assertForbidden();
    $this->get(route('case-studies.edit', $study))->assertForbidden();
});

it('resolves no sender when the form sends none', function () {
    expect(app(CaseStudySenderService::class)->resolve([]))->toBe(['sender_type' => null, 'sender_committee_id' => null, 'sender_name' => null]);
});

it('lets a pending study keep a committee that was deactivated, but offers no inactive committee to a new study', function () {
    $committee = senderCommittee('لجنة أُوقفت لاحقاً', false);
    $study = CaseStudy::factory()->create(['sender_type' => 'committee', 'sender_committee_id' => $committee->id, 'sender_name' => $committee->name]);
    $body = ['family_size' => '5', 'housing_type' => 'owned', 'case_description' => 'وصف الحالة', 'sender_type' => 'committee', 'sender_committee_id' => $committee->id];

    $this->actingAs(senderWriter())->get(route('case-studies.edit', $study))
        ->assertInertia(fn (Assert $page) => $page->has('options.committees', 1));
    $this->put(route('case-studies.update', $study), $body)->assertSessionHasNoErrors();
    $this->get(route('case-studies.create'))->assertInertia(fn (Assert $page) => $page->has('options.committees', 0));

    $other = CaseStudy::factory()->create();
    $this->putJson(route('case-studies.update', $other), $body)->assertUnprocessable()->assertJsonValidationErrors('sender_committee_id');
});

it('asks a disbursed study that has no sender for one, also when only its amount is corrected', function () {
    FakeViteManifest::install();
    $study = CaseStudy::factory()->disbursed()->create();
    $admin = AuthorizationHelpers::superAdmin();
    $money = Edit::money($admin, $study, ['amount' => '150']);
    $body = ['family_size' => '5', 'housing_type' => 'owned', 'case_description' => 'وصف الحالة'];

    $this->actingAs($admin)->putJson(route('case-studies.update', $study), $body + $money)
        ->assertUnprocessable()->assertJsonValidationErrors('sender_type');
    expect($study->fresh()->amount)->toBe('100.00');

    Edit::save($admin, $study, $money)->assertSessionHasNoErrors();
    expect($study->fresh()->amount)->toBe('150.00')->and($study->fresh()->sender_name)->toBe('جهة تجريبية');
    FakeViteManifest::remove();
});
