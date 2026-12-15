<?php

use App\Enums\CaseStudySenderType;
use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Enums\HousingType;
use App\Models\CaseStudy;
use App\Models\Committee;
use App\Models\Governorate;
use App\Models\Person;
use App\Services\DisbursementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CaseStudyFormInput as Form;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

const REPEAT_PERMISSIONS = ['case_studies.view', 'case_studies.create', 'disbursements.approve'];

/** A disbursed study with every field the create form requires, of a person who is in a governorate. */
function disbursedSource(array $state = [], ?Person $person = null): CaseStudy
{
    $person ??= Person::factory()->create(['governorate_id' => Governorate::factory()->create()->id]);

    return CaseStudy::factory()->disbursed()->create([
        'person_id' => $person->id,
        'task_title' => 'مهمة تجريبية',
        'family_size' => 6,
        'housing_type' => HousingType::Rented,
        'housing_condition' => 'سكن تجريبي',
        'rent_amount' => '150.00',
        'rent_currency' => Currency::Ils,
        'case_description' => 'وصف تجريبي للتكرار',
        'sender_type' => CaseStudySenderType::Other,
        'sender_name' => 'جهة تجريبية',
        'amount' => '100.00',
        'currency' => Currency::Usd,
        ...$state,
    ]);
}

/** @param  array<string, mixed>  $overrides */
function repeatBody(array $overrides = []): array
{
    return ['amount' => '220.50', 'currency' => 'ILS', ...$overrides];
}

it('creates a new disbursed study that copies the fields of the source and leaves the source untouched', function () {
    $source = disbursedSource();
    $before = $source->fresh()->getAttributes();
    $user = Form::user(REPEAT_PERMISSIONS);

    $response = $this->actingAs($user)->post(route('case-studies.repeat', $source), repeatBody());

    $copy = CaseStudy::query()->where('id', '!=', $source->id)->sole();
    $response->assertRedirect(route('case-studies.show', $copy))->assertSessionHas('status');
    expect($copy->status)->toBe(CaseStudyStatus::Disbursed)
        ->and($copy->person_id)->toEqual($source->person_id)
        ->and($copy->amount)->toBe('220.50')
        ->and($copy->currency)->toBe(Currency::Ils)
        ->and($copy->disbursed_by)->toEqual($user->id)
        ->and($copy->task_title)->toBe('مهمة تجريبية')
        ->and($copy->family_size)->toEqual(6)
        ->and($copy->housing_type)->toBe(HousingType::Rented)
        ->and($copy->rent_amount)->toBe('150.00')
        ->and($copy->case_description)->toBe('وصف تجريبي للتكرار')
        ->and($copy->sender_name)->toBe('جهة تجريبية')
        ->and($copy->outgoing_number)->not->toBe($source->outgoing_number)
        ->and($copy->letter_date->toDateString())->toBe(now(config('app.business_timezone'))->toDateString())
        ->and($copy->person_snapshot)->toHaveKey('full_name')
        ->and($source->fresh()->getAttributes())->toBe($before);
});

it('takes the snapshot and the governorate from the person as they are now', function () {
    $source = disbursedSource();
    $moved = Governorate::factory()->create();
    $source->person->update(['full_name' => 'اسم جديد للشخص', 'governorate_id' => $moved->id]);

    $this->actingAs(Form::user(REPEAT_PERMISSIONS))->post(route('case-studies.repeat', $source), repeatBody());

    $copy = CaseStudy::query()->where('id', '!=', $source->id)->sole();
    expect($copy->person_snapshot['full_name'])->toBe('اسم جديد للشخص')
        ->and($copy->governorate_id)->toEqual($moved->id)
        ->and($source->fresh()->person_snapshot['full_name'])->not->toBe('اسم جديد للشخص');
});

it('writes a created entry that names the repeated study and a disbursement entry', function () {
    $source = disbursedSource();

    $this->actingAs(Form::user(REPEAT_PERMISSIONS))->post(route('case-studies.repeat', $source), repeatBody());

    $copy = CaseStudy::query()->where('id', '!=', $source->id)->sole();
    $entries = Activity::query()->where('subject_type', $copy->getMorphClass())->where('subject_id', $copy->id)->get();
    $created = $entries->firstWhere('event', 'created');
    expect($entries)->toHaveCount(2)
        ->and($created->properties['attributes']['repeats_case_study_id'])->toEqual($source->id)
        ->and(Activity::query()->where('subject_id', $source->id)->where('subject_type', $source->getMorphClass())->count())->toBe(0);
});

it('keeps the printed name of a committee that was deactivated since', function () {
    $committee = Committee::factory()->create(['name' => 'اسم اللجنة الحالي', 'name_normalized' => 'اسم اللجنة الحالي', 'is_active' => false]);
    $source = disbursedSource(['sender_type' => CaseStudySenderType::Committee, 'sender_committee_id' => $committee->id, 'sender_name' => 'الاسم المطبوع القديم']);

    $this->actingAs(Form::user(REPEAT_PERMISSIONS))->post(route('case-studies.repeat', $source), repeatBody())->assertRedirect();

    $copy = CaseStudy::query()->where('id', '!=', $source->id)->sole();
    expect($copy->sender_committee_id)->toEqual($committee->id)->and($copy->sender_name)->toBe('الاسم المطبوع القديم');
});

it('rolls the new study and its number back when the disbursement fails', function () {
    $source = disbursedSource();
    $this->mock(DisbursementService::class)->shouldReceive('approve')->andThrow(new RuntimeException('fail'));
    $user = Form::user(REPEAT_PERMISSIONS);

    $this->actingAs($user)->withoutExceptionHandling();
    expect(fn () => $this->post(route('case-studies.repeat', $source), repeatBody()))->toThrow(RuntimeException::class);

    expect(CaseStudy::withTrashed()->count())->toBe(1);
});

it('refuses a study that is not disbursed, with nothing created', function (CaseStudyStatus $status) {
    $source = disbursedSource(['status' => $status, 'amount' => null, 'currency' => null]);

    $this->actingAs(Form::user(REPEAT_PERMISSIONS))->postJson(route('case-studies.repeat', $source), repeatBody())
        ->assertUnprocessable()->assertJsonValidationErrors('repeat');

    expect(CaseStudy::query()->count())->toBe(1);
})->with([CaseStudyStatus::Pending, CaseStudyStatus::Rejected]);

it('refuses a deleted study with 404 and the study of a deleted person with 422', function () {
    $user = Form::user(REPEAT_PERMISSIONS);
    $gone = disbursedSource();
    $gone->delete();
    $orphan = disbursedSource();
    $orphan->person->delete();

    $this->actingAs($user)->postJson(route('case-studies.repeat', $gone), repeatBody())->assertNotFound();
    $this->actingAs($user)->postJson(route('case-studies.repeat', $orphan), repeatBody())->assertUnprocessable()->assertJsonValidationErrors('repeat');
    expect(CaseStudy::query()->count())->toBe(1);
});

it('refuses a source without a sending party in Arabic', function () {
    $source = disbursedSource(['sender_type' => null, 'sender_name' => null]);

    $response = $this->actingAs(Form::user(REPEAT_PERMISSIONS))->postJson(route('case-studies.repeat', $source), repeatBody());

    $response->assertUnprocessable();
    expect($response->json('errors.repeat.0'))->toContain('ناقصة')->and(CaseStudy::query()->count())->toBe(1);
});

it('validates the amount, the currency and the fund', function (array $body, string $field) {
    $source = disbursedSource();

    $this->actingAs(Form::user(REPEAT_PERMISSIONS))->postJson(route('case-studies.repeat', $source), $body)
        ->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'no amount' => [['currency' => 'ILS'], 'amount'],
    'zero amount' => [['amount' => '0', 'currency' => 'ILS'], 'amount'],
    'bad currency' => [['amount' => '5', 'currency' => 'XXX'], 'currency'],
    'unknown fund' => [['amount' => '5', 'currency' => 'ILS', 'budget_fund_id' => 999999], 'budget_fund_id'],
]);

it('answers 403 when any one of the three permissions is missing', function (string $missing) {
    $source = disbursedSource();
    $user = Form::user(array_values(array_diff(REPEAT_PERMISSIONS, [$missing])));

    $this->actingAs($user)->postJson(route('case-studies.repeat', $source), repeatBody())->assertForbidden();

    expect(CaseStudy::query()->count())->toBe(1);
})->with(REPEAT_PERMISSIONS);

it('shows the repeat panel on the page of a disbursed study and hides it where it must not show', function () {
    $source = disbursedSource();
    $pending = CaseStudy::factory()->create(['person_id' => $source->person_id]);

    $this->actingAs(Form::user([...REPEAT_PERMISSIONS, 'correspondences.view']))->get(route('case-studies.show', $source))
        ->assertInertia(fn ($page) => $page->where('repeat.mode', 'dialog')->where('repeat.complete', true)
            ->where('repeat.pending.id', $pending->id)->where('repeat.source.currency', 'USD')->has('repeat.budget'));

    $this->actingAs(Form::user(['case_studies.view', 'case_studies.create']))->get(route('case-studies.show', $source))
        ->assertInertia(fn ($page) => $page->where('repeat.mode', 'form'));

    $this->actingAs(Form::user(['case_studies.view']))->get(route('case-studies.show', $source))
        ->assertInertia(fn ($page) => $page->where('repeat', null));
    $this->actingAs(Form::user(REPEAT_PERMISSIONS))->get(route('case-studies.show', $pending))
        ->assertInertia(fn ($page) => $page->where('repeat', null));
});

it('sends the person to the filled form when the source lacks a required field', function () {
    $source = disbursedSource(['sender_type' => null, 'sender_name' => null]);

    $this->actingAs(Form::user(REPEAT_PERMISSIONS))->get(route('case-studies.show', $source))
        ->assertInertia(fn ($page) => $page->where('repeat.mode', 'form')->where('repeat.complete', false));
});

it('opens the create form filled from a study with ?from and refuses without case_studies.view or for a missing study', function () {
    $source = disbursedSource();

    $this->actingAs(Form::user(REPEAT_PERMISSIONS))->get(route('case-studies.create', ['from' => $source->id]))
        ->assertInertia(fn ($page) => $page->where('prefill.state', 'found')->where('prefill.person.id', $source->person_id)
            ->where('source.study.family_size', '6')->where('source.study.rent_amount', '150.00')->where('source.sender.sender_name', 'جهة تجريبية'));

    $this->actingAs(Form::user(['case_studies.create']))->get(route('case-studies.create', ['from' => $source->id]))->assertForbidden();
    $this->actingAs(Form::user(REPEAT_PERMISSIONS))->get(route('case-studies.create', ['from' => 999999]))->assertNotFound();
});

it('leaves an inactive committee empty in the filled form, and lets ?from win over ?person', function () {
    $committee = Committee::factory()->create(['name' => 'لجنة معطلة للتجربة', 'name_normalized' => 'لجنة معطلة للتجربة', 'is_active' => false]);
    $source = disbursedSource(['sender_type' => CaseStudySenderType::Committee, 'sender_committee_id' => $committee->id, 'sender_name' => 'لجنة معطلة للتجربة']);
    $other = Person::factory()->create();

    $this->actingAs(Form::user(REPEAT_PERMISSIONS))->get(route('case-studies.create', ['from' => $source->id, 'person' => $other->id]))
        ->assertInertia(fn ($page) => $page->where('source.sender.sender_committee_id', '')->where('prefill.person.id', $source->person_id));
});
