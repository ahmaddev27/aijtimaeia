<?php

use App\Enums\AuditLogName;
use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Models\Person;
use App\Models\User;
use App\Services\CaseStudies\CaseStudyLetterService;
use App\Services\Pdf\CaseStudyLetterRenderer;
use App\Support\BusinessTime;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\CaseStudyFormInput;

uses(RefreshDatabase::class);

function studyEditor(array $permissions = ['case_studies.update']): User
{
    $user = User::factory()->create();
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
        $user->givePermissionTo($permission);
    }

    return $user;
}

/** @return array<string, mixed> */
function editBody(array $overrides = []): array
{
    return $overrides + [
        'task_title' => 'مهمة جديدة',
        'sender_type' => 'other',
        'sender_name' => 'جهة تجريبية',
        'family_size' => '7',
        'housing_type' => 'owned',
        'housing_condition' => 'جيدة',
        'case_description' => 'وصف معدّل',
    ];
}

it('opens the edit form of a pending study with its current values', function () {
    $study = CaseStudy::factory()->create();

    $this->actingAs(studyEditor())->get(route('case-studies.edit', $study))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('case-studies/edit')
            ->where('study.id', $study->id)
            ->where('study.values.family_size', '5')
            ->missing('study.values.amount')
            ->missing('study.values.currency')
            ->has('options.housing_types'));
});

it('sends a rejected study back to its page with the refusal as an error when the form is opened', function () {
    $study = CaseStudy::factory()->rejected()->create();

    $this->actingAs(studyEditor(['case_studies.update', 'case_studies.view']))->get(route('case-studies.edit', $study))
        ->assertRedirect(route('case-studies.show', $study))
        ->assertSessionHas('error', __('case_studies.errors.not_pending_update'))
        ->assertSessionMissing('status');
});

it('sends an editor without case_studies.view back to where they came from, not to a page that would 403', function () {
    $study = CaseStudy::factory()->rejected()->create();

    $this->actingAs(studyEditor())->from('/dashboard')->get(route('case-studies.edit', $study))
        ->assertRedirect('/dashboard')
        ->assertSessionHas('error', __('case_studies.errors.not_pending_update'));
});

it('sends an editor without case_studies.view to the dashboard after saving when there is no previous page', function () {
    $study = CaseStudy::factory()->create();

    $this->actingAs(studyEditor())->put(route('case-studies.update', $study), editBody())
        ->assertRedirect(route('dashboard'));
});

it('updates the study and the snapshot, audits old and new values and bumps the version', function () {
    $study = CaseStudy::factory()->create([
        'task_title' => 'مهمة قديمة',
        'person_snapshot' => ['full_name' => 'اسم تجريبي', 'task_title' => 'مهمة قديمة', 'address' => 'عنوان'],
    ]);
    $name = $study->person->full_name;
    $before = DataVersion::current();

    $this->actingAs(studyEditor(['case_studies.update', 'case_studies.view']))->put(route('case-studies.update', $study), editBody())
        ->assertRedirect(route('case-studies.show', $study));

    $fresh = $study->fresh();
    expect($fresh->family_size)->toBe(7)
        ->and($fresh->amount)->toBeNull()
        ->and($fresh->person_snapshot['task_title'])->toBe('مهمة جديدة')
        ->and($fresh->person_snapshot['full_name'])->toBe($name)
        ->and(DataVersion::current())->toBeGreaterThan($before);

    $entry = Activity::query()->where('log_name', AuditLogName::CaseStudy->value)->where('event', 'updated')->first();
    expect($entry)->not->toBeNull()
        ->and($entry->subject_id)->toBe($study->id)
        ->and(json_encode($entry->attribute_changes))->toContain('family_size');
});

it('rebuilds the snapshot from the live person when a pending study is edited, and the letter shows it', function () {
    $study = CaseStudy::factory()->create(['person_snapshot' => ['full_name' => 'الاسم وقت الكتابة', 'gender' => 'male', 'marital_status' => 'single']]);
    $study->person->update(['full_name' => 'اسم آخر بعد الكتابة', 'gender' => 'male', 'marital_status' => 'single']);

    $this->actingAs(studyEditor())->put(route('case-studies.update', $study), editBody())->assertRedirect();

    $fresh = $study->fresh();
    $html = app(CaseStudyLetterRenderer::class)->html(app(CaseStudyLetterService::class)->data($fresh));
    expect($fresh->person_snapshot['full_name'])->toBe('اسم آخر بعد الكتابة')
        ->and($fresh->person_snapshot['task_title'])->toBe('مهمة جديدة')
        ->and($html)->toContain('اسم آخر بعد الكتابة')->not->toContain('الاسم وقت الكتابة');
});

it('keeps what the study knows and the registry lacks when a pending study is edited', function () {
    $study = CaseStudy::factory()->create(['person_snapshot' => ['full_name' => 'اسم تجريبي', 'gender' => 'female', 'marital_status' => 'divorced', 'address' => 'عنوان قديم']]);
    $study->person->update(['gender' => null, 'marital_status' => null, 'address' => 'عنوان السجل']);

    $this->actingAs(studyEditor())->put(route('case-studies.update', $study), editBody())->assertRedirect();

    expect($study->fresh()->person_snapshot)->toMatchArray(['gender' => 'female', 'marital_status' => 'divorced', 'address' => 'عنوان السجل']);
});

it('keeps the governorate of a pending study when it is edited, also when the person is in another one', function () {
    $before = Governorate::factory()->create();
    $study = CaseStudy::factory()->create(['governorate_id' => $before->id]);
    $study->person->update(['governorate_id' => Governorate::factory()->create()->id]);

    $this->actingAs(studyEditor())->put(route('case-studies.update', $study), editBody())->assertRedirect();

    expect($study->fresh()->governorate_id)->toBe($before->id);
});

it('keeps the governorate and the snapshot place of a study recorded on another governorate than the person', function () {
    $fileGovernorate = Governorate::factory()->create(['name' => 'محافظة الوادي']);
    $study = CaseStudy::factory()->create(['governorate_id' => $fileGovernorate->id, 'person_snapshot' => ['full_name' => 'اسم تجريبي', 'governorate' => $fileGovernorate->name, 'sector' => null, 'region' => null]]);

    $this->actingAs(studyEditor())->put(route('case-studies.update', $study), editBody(['case_description' => 'وصف جديد']))->assertRedirect();

    $fresh = $study->fresh();
    expect($fresh->governorate_id)->toBe($fileGovernorate->id)
        ->and($fresh->person_snapshot['governorate'])->toBe($fileGovernorate->name)
        ->and($fresh->person_snapshot['sector'])->toBeNull()
        ->and($fresh->case_description)->toBe('وصف جديد');
});

it('gives a study that has no governorate the one its person has', function () {
    $study = CaseStudy::factory()->create(['governorate_id' => null]);
    $study->person->update(['governorate_id' => Governorate::factory()->create()->id]);

    $this->actingAs(studyEditor())->put(route('case-studies.update', $study), editBody())->assertRedirect();

    expect($study->fresh()->governorate_id)->toBe($study->person->governorate_id);
});

it('keeps the governorate of a disbursed study whose person moved', function () {
    $study = CaseStudy::factory()->disbursed()->create();
    $before = $study->governorate_id;
    $study->person->update(['governorate_id' => Governorate::factory()->create()->id]);

    $this->actingAs(studyEditor())->put(route('case-studies.update', $study), editBody())->assertSessionHasNoErrors();

    expect($study->fresh()->governorate_id)->toBe($before)->and($study->fresh()->case_description)->toBe('وصف معدّل');
});

it('keeps the snapshot when the edit of a rejected study is refused', function () {
    $study = CaseStudy::factory()->rejected()->create(['person_snapshot' => ['full_name' => 'الاسم وقت الكتابة']]);
    $study->person->update(['full_name' => 'اسم آخر بعد الكتابة']);

    $this->actingAs(studyEditor())->putJson(route('case-studies.update', $study), editBody())->assertUnprocessable();

    expect($study->fresh()->person_snapshot)->toBe(['full_name' => 'الاسم وقت الكتابة']);
});

it('clears the rent when the housing type stops being rented', function () {
    $study = CaseStudy::factory()->create(['housing_type' => 'rented', 'rent_amount' => 100, 'rent_currency' => 'USD']);

    $this->actingAs(studyEditor())->put(route('case-studies.update', $study), editBody())->assertRedirect();

    expect($study->fresh()->rent_amount)->toBeNull()->and($study->fresh()->rent_currency)->toBeNull();
});

it('refuses to update a rejected study with an Arabic message', function () {
    $study = CaseStudy::factory()->rejected()->create();

    $this->actingAs(studyEditor())->putJson(route('case-studies.update', $study), editBody())
        ->assertUnprocessable()
        ->assertJsonPath('errors.status.0', __('case_studies.errors.not_pending_update'));

    expect($study->fresh()->family_size)->toBe(5)
        ->and(Activity::query()->where('event', 'updated')->count())->toBe(0);
});

it('refuses a rejected study also to the super admin, whom the policies never stop', function () {
    $study = CaseStudy::factory()->rejected()->create();

    $this->actingAs(AuthorizationHelpers::superAdmin())->putJson(route('case-studies.update', $study), editBody())
        ->assertUnprocessable()
        ->assertJsonPath('errors.status.0', __('case_studies.errors.not_pending_update'));
    $this->get(route('case-studies.edit', $study))
        ->assertRedirect(route('case-studies.show', $study))
        ->assertSessionHas('error', __('case_studies.errors.not_pending_update'));

    expect($study->fresh()->family_size)->toBe(5)
        ->and(Activity::query()->where('event', 'updated')->count())->toBe(0);
});

it('takes no money for a pending study, and saves it without the money', function () {
    $study = CaseStudy::factory()->create();
    $money = [
        'amount' => '999', 'currency' => 'USD', 'budget_fund_id' => null, 'budget_governorate_id' => null,
        'disbursed_on' => BusinessTime::today()->toDateString(), 'disbursement_seen' => str_repeat('a', 64),
    ];
    $user = studyEditor(['case_studies.update', 'disbursements.approve', 'disbursements.revert']);

    $this->actingAs($user)->putJson(route('case-studies.update', $study), editBody() + $money)
        ->assertUnprocessable()
        ->assertJsonPath('errors.status.0', __('case_studies.errors.money_not_disbursed'));
    expect($study->fresh()->amount)->toBeNull()->and($study->fresh()->family_size)->toBe(5);

    $this->put(route('case-studies.update', $study), editBody())->assertSessionHasNoErrors();
    expect($study->fresh()->family_size)->toBe(7)->and($study->fresh()->amount)->toBeNull();
});

it('validates the study fields with the create rules', function () {
    $study = CaseStudy::factory()->create();

    $this->actingAs(studyEditor())->putJson(route('case-studies.update', $study), editBody(['family_size' => '0', 'housing_type' => 'rented']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['family_size', 'rent_amount', 'rent_currency']);
});

it('accepts Arabic-Indic digits in the numbers', function () {
    $study = CaseStudy::factory()->create();

    $this->actingAs(studyEditor())->put(route('case-studies.update', $study), editBody(['family_size' => '٩', 'housing_type' => 'rented', 'rent_amount' => '١٢٠', 'rent_currency' => 'ILS']))->assertRedirect();

    expect($study->fresh()->family_size)->toBe(9)->and($study->fresh()->rent_amount)->toBe('120.00');
});

it('answers 404 for a study that does not exist or is deleted', function () {
    $study = CaseStudy::factory()->create();
    $study->delete();
    $user = studyEditor();

    $this->actingAs($user)->putJson(route('case-studies.update', $study->id), editBody())->assertNotFound();
    $this->actingAs($user)->get(route('case-studies.edit', 999999))->assertNotFound();
});

it('answers 403 on both routes without case_studies.update', function () {
    $study = CaseStudy::factory()->create();
    $user = studyEditor(['case_studies.view']);

    $this->actingAs($user)->get(route('case-studies.edit', $study))->assertForbidden();
    $this->actingAs($user)->putJson(route('case-studies.update', $study), editBody())->assertForbidden();
});

it('tells the page which of the edit and delete buttons the user may have', function (array $permissions, bool $update, bool $delete) {
    $study = CaseStudy::factory()->create();

    $this->actingAs(studyEditor(['case_studies.view', ...$permissions]))->get(route('case-studies.show', $study))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('can_update', $update)->where('can_delete', $delete)->where('study.status', 'pending'));
})->with([
    'both' => [['case_studies.update', 'case_studies.delete'], true, true],
    'update only' => [['case_studies.update'], true, false],
    'none' => [[], false, false],
]);

it('shows the study page without a change history and with the person earlier letters', function () {
    $person = Person::factory()->create();
    $earlier = CaseStudy::factory()->for($person)->disbursed()->create();
    $study = CaseStudy::factory()->for($person)->create();

    $this->actingAs(studyEditor(['case_studies.view']))->get(route('case-studies.show', $study))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->missing('history')
            ->has('study.previous_letters', 1)
            ->where('study.previous_letters.0.id', $earlier->id)
            ->where('study.previous_letters.0.status', 'disbursed'));
});

it('refuses a rent amount with more than two decimals', function () {
    $study = CaseStudy::factory()->create();

    $this->actingAs(studyEditor())->putJson(route('case-studies.update', $study), editBody(['housing_type' => 'rented', 'rent_amount' => '100.005', 'rent_currency' => 'USD']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('rent_amount');

    $this->actingAs(studyEditor())->putJson(route('case-studies.update', $study), editBody(['housing_type' => 'rented', 'rent_amount' => '100.5', 'rent_currency' => 'USD']))
        ->assertSessionHasNoErrors();
});

it('saves an imported study whose family size, housing and description are empty', function () {
    $study = CaseStudy::factory()->create(['family_size' => null, 'housing_type' => null, 'case_description' => null]);

    $this->actingAs(studyEditor())->put(route('case-studies.update', $study), editBody(['family_size' => '', 'housing_type' => '', 'case_description' => '']))
        ->assertSessionHasNoErrors();

    $fresh = $study->fresh();
    expect($fresh->family_size)->toBeNull()->and($fresh->housing_type)->toBeNull()->and($fresh->case_description)->toBeNull();
});

it('still requires family size, housing and description to create a study', function () {
    $user = studyEditor(['case_studies.create', 'case_studies.view', 'persons.create']);
    $body = CaseStudyFormInput::body(null, study: ['family_size' => '', 'housing_type' => '', 'case_description' => '']);

    $this->actingAs($user)->postJson(route('case-studies.store'), $body)
        ->assertJsonValidationErrors(['family_size', 'housing_type', 'case_description']);
});
