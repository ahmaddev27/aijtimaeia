<?php

use App\Enums\CaseStudySenderType;
use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Enums\HousingType;
use App\Models\CaseStudy;
use App\Models\Committee;
use App\Models\Governorate;
use App\Models\Person;
use App\Services\Budgets\BudgetCardService;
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
        // A person is entered once a month, so the repeated payment is of an earlier one.
        'disbursed_at' => now()->subMonthsNoOverflow(2),
        ...$state,
    ]);
}

/** @param  array<string, mixed>  $overrides */
function repeatBody(CaseStudy $source, array $overrides = []): array
{
    // What the dialog posts back: the person's disbursed studies it saw.
    $seen = CaseStudy::query()->where('person_id', $source->person_id)->where('status', CaseStudyStatus::Disbursed)->count();

    return ['amount' => '220.50', 'currency' => 'ILS', 'seen_disbursements' => $seen, ...$overrides];
}

it('creates a new disbursed study that copies the fields of the source and leaves the source untouched', function () {
    $source = disbursedSource();
    $before = $source->fresh()->getAttributes();
    $user = Form::user(REPEAT_PERMISSIONS);

    $response = $this->actingAs($user)->post(route('case-studies.repeat', $source), repeatBody($source));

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

    $this->actingAs(Form::user(REPEAT_PERMISSIONS))->post(route('case-studies.repeat', $source), repeatBody($source));

    $copy = CaseStudy::query()->where('id', '!=', $source->id)->sole();
    expect($copy->person_snapshot['full_name'])->toBe('اسم جديد للشخص')
        ->and($copy->governorate_id)->toEqual($moved->id)
        ->and($source->fresh()->person_snapshot['full_name'])->not->toBe('اسم جديد للشخص');
});

it('carries over what the repeated study knows and the registry lacks', function () {
    $source = disbursedSource(['person_snapshot' => ['full_name' => 'اسم تجريبي', 'gender' => 'male', 'marital_status' => 'married']]);
    $source->person->update(['gender' => null, 'marital_status' => null]);

    $this->actingAs(Form::user(REPEAT_PERMISSIONS))->post(route('case-studies.repeat', $source), repeatBody($source))->assertSessionHasNoErrors();

    expect(CaseStudy::query()->where('id', '!=', $source->id)->sole()->person_snapshot)->toMatchArray(['gender' => 'male', 'marital_status' => 'married']);
});

it('writes a created entry that names the repeated study and a disbursement entry', function () {
    $source = disbursedSource();

    $this->actingAs(Form::user(REPEAT_PERMISSIONS))->post(route('case-studies.repeat', $source), repeatBody($source));

    $copy = CaseStudy::query()->where('id', '!=', $source->id)->sole();
    $entries = Activity::query()->where('subject_type', $copy->getMorphClass())->where('subject_id', $copy->id)->get();
    $created = $entries->firstWhere('event', 'created');
    expect($entries)->toHaveCount(2)
        ->and($created->attribute_changes['attributes']['repeats_case_study_id'])->toEqual($source->id)
        ->and(Activity::query()->where('subject_id', $source->id)->where('subject_type', $source->getMorphClass())->count())->toBe(0);
});

it('keeps the printed name of a committee that was deactivated since', function () {
    $committee = Committee::factory()->create(['name' => 'اسم اللجنة الحالي', 'name_normalized' => 'اسم اللجنة الحالي', 'is_active' => false]);
    $source = disbursedSource(['sender_type' => CaseStudySenderType::Committee, 'sender_committee_id' => $committee->id, 'sender_name' => 'الاسم المطبوع القديم']);

    $this->actingAs(Form::user(REPEAT_PERMISSIONS))->post(route('case-studies.repeat', $source), repeatBody($source))->assertRedirect();

    $copy = CaseStudy::query()->where('id', '!=', $source->id)->sole();
    expect($copy->sender_committee_id)->toEqual($committee->id)->and($copy->sender_name)->toBe('الاسم المطبوع القديم');
});

it('rolls the new study and its number back when the disbursement fails', function () {
    $source = disbursedSource();
    $this->mock(DisbursementService::class)->shouldReceive('approve')->andThrow(new RuntimeException('fail'));
    $user = Form::user(REPEAT_PERMISSIONS);

    $this->actingAs($user)->withoutExceptionHandling();
    expect(fn () => $this->post(route('case-studies.repeat', $source), repeatBody($source)))->toThrow(RuntimeException::class);

    expect(CaseStudy::withTrashed()->count())->toBe(1);
});

it('refuses to repeat in a month the person already has a study in', function () {
    $source = disbursedSource(['disbursed_at' => now()]);

    $response = $this->actingAs(Form::user(REPEAT_PERMISSIONS))->postJson(route('case-studies.repeat', $source), repeatBody($source));

    $response->assertUnprocessable()->assertJsonValidationErrors('repeat');
    expect($response->json('errors.repeat.0'))->toContain('مرة واحدة في الشهر')->and(CaseStudy::query()->count())->toBe(1);
});

it('refuses a study that is not disbursed, with nothing created', function (CaseStudyStatus $status) {
    $source = disbursedSource(['status' => $status, 'amount' => null, 'currency' => null]);

    $this->actingAs(Form::user(REPEAT_PERMISSIONS))->postJson(route('case-studies.repeat', $source), repeatBody($source))
        ->assertUnprocessable()->assertJsonValidationErrors('repeat');

    expect(CaseStudy::query()->count())->toBe(1);
})->with([CaseStudyStatus::Pending, CaseStudyStatus::Rejected]);

it('refuses a deleted study with 404 and the study of a deleted person with 422', function () {
    $user = Form::user(REPEAT_PERMISSIONS);
    $gone = disbursedSource();
    $gone->delete();
    $orphan = disbursedSource();
    $orphan->person->delete();

    $this->actingAs($user)->postJson(route('case-studies.repeat', $gone), repeatBody($gone))->assertNotFound();
    $this->actingAs($user)->postJson(route('case-studies.repeat', $orphan), repeatBody($orphan))->assertUnprocessable()->assertJsonValidationErrors('repeat');
    expect(CaseStudy::query()->count())->toBe(1);
});

it('refuses a source without a sending party in Arabic', function () {
    $source = disbursedSource(['sender_type' => null, 'sender_name' => null]);

    $response = $this->actingAs(Form::user(REPEAT_PERMISSIONS))->postJson(route('case-studies.repeat', $source), repeatBody($source));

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

    $this->actingAs($user)->postJson(route('case-studies.repeat', $source), repeatBody($source))->assertForbidden();

    expect(CaseStudy::query()->count())->toBe(1);
})->with(REPEAT_PERMISSIONS);

it('shows the repeat panel on the page of a disbursed study and hides it where it must not show', function () {
    $source = disbursedSource();
    $pending = CaseStudy::factory()->create(['person_id' => $source->person_id]);

    $this->actingAs(Form::user([...REPEAT_PERMISSIONS, 'correspondences.view']))->get(route('case-studies.show', $source))
        ->assertInertia(fn ($page) => $page->where('repeat.mode', 'dialog')->where('repeat.complete', true)
            ->where('repeat.pending.id', $pending->id)->where('repeat.source.currency', 'USD')->where('repeat.disbursed_count', 1)->missing('repeat.budget'));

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

it('refuses the same payload posted twice: only one new study is created', function () {
    $source = disbursedSource();
    $user = Form::user(REPEAT_PERMISSIONS);
    $body = repeatBody($source);

    $this->actingAs($user)->postJson(route('case-studies.repeat', $source), $body)->assertRedirect();
    $again = $this->actingAs($user)->postJson(route('case-studies.repeat', $source), $body);

    $again->assertUnprocessable()->assertJsonValidationErrors('repeat');
    expect($again->json('errors.repeat.0'))->toContain('تغيّرت دراسات')->and(CaseStudy::query()->count())->toBe(2);
});

it('refuses a stale dialog when the person was paid through another study, and accepts a fresh count', function () {
    $source = disbursedSource();
    $stale = repeatBody($source);
    disbursedSource(person: $source->person);
    $user = Form::user(REPEAT_PERMISSIONS);

    $this->actingAs($user)->postJson(route('case-studies.repeat', $source), $stale)->assertUnprocessable()->assertJsonValidationErrors('repeat');
    expect(CaseStudy::query()->count())->toBe(2);

    $this->actingAs($user)->postJson(route('case-studies.repeat', $source), repeatBody($source))->assertRedirect();
    expect(CaseStudy::query()->count())->toBe(3);
});

it('refuses a dialog opened before a disbursed study of the person was deleted, with a sentence that fits', function () {
    $source = disbursedSource();
    $other = disbursedSource(person: $source->person);
    $stale = repeatBody($source);
    $other->delete();
    $user = Form::user(REPEAT_PERMISSIONS);

    $response = $this->actingAs($user)->postJson(route('case-studies.repeat', $source), $stale);

    $response->assertUnprocessable()->assertJsonValidationErrors('repeat');
    expect($response->json('errors.repeat.0'))->toContain('أعد تحميل الصفحة')->and($response->json('errors.repeat.0'))->toContain('حذف دراسة مصروفة')
        ->and(CaseStudy::query()->count())->toBe(1);

    $this->actingAs($user)->postJson(route('case-studies.repeat', $source), repeatBody($source))->assertRedirect();
});

it('requires the count the dialog saw', function () {
    $source = disbursedSource();

    $this->actingAs(Form::user(REPEAT_PERMISSIONS))->postJson(route('case-studies.repeat', $source), ['amount' => '5', 'currency' => 'ILS'])
        ->assertUnprocessable()->assertJsonValidationErrors('seen_disbursements');
});

it('builds the budget only when the dialog asks for it', function () {
    $source = disbursedSource();
    $user = Form::user(REPEAT_PERMISSIONS);
    // Exactly one call in the whole test: the plain view must not make it, the reload does.
    $this->mock(BudgetCardService::class)->shouldReceive('forCard')->once()->andReturn(['remaining' => [], 'funds' => [], 'warning' => null]);

    $this->actingAs($user)->get(route('case-studies.show', $source))
        ->assertInertia(fn ($page) => $page->where('repeat.mode', 'dialog')->missing('repeat_budget'));

    $this->actingAs($user)->get(route('case-studies.show', $source))
        ->assertInertia(fn ($page) => $page->reloadOnly('repeat_budget', fn ($reload) => $reload->has('repeat_budget.funds')));
});

it('charges the repeated study to the chosen governorate and refuses a fund together with it', function () {
    $source = disbursedSource();
    $other = Governorate::factory()->create();
    $user = Form::user(REPEAT_PERMISSIONS);

    $this->actingAs($user)->postJson(route('case-studies.repeat', $source), repeatBody($source, ['budget_governorate_id' => $other->id, 'budget_fund_id' => 999]))
        ->assertUnprocessable()->assertJsonValidationErrors('budget_governorate_id');
    expect(CaseStudy::query()->count())->toBe(1);

    $this->actingAs($user)->post(route('case-studies.repeat', $source), repeatBody($source, ['budget_governorate_id' => $other->id]))->assertSessionHasNoErrors();

    $copy = CaseStudy::query()->where('id', '!=', $source->id)->sole();
    expect($copy->budget_governorate_id)->toBe($other->id)->and($copy->governorate_id)->not->toBe($other->id);
});
