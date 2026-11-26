<?php

use App\Enums\AuditLogName;
use App\Models\CaseStudy;
use App\Models\Person;
use App\Models\User;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;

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
        'family_size' => '7',
        'housing_type' => 'owned',
        'housing_condition' => 'جيدة',
        'case_description' => 'وصف معدّل',
        'amount' => '250.50',
        'currency' => 'ILS',
    ];
}

it('opens the edit form of a pending study with its current values', function () {
    $study = CaseStudy::factory()->create();

    $this->actingAs(studyEditor())->get(route('case-studies.edit', $study))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('case-studies/edit')
            ->where('study.id', $study->id)
            ->where('study.values.family_size', '5')
            ->where('study.values.currency', 'USD')
            ->has('options.housing_types'));
});

it('sends a disbursed or rejected study back to its page when the form is opened', function (string $state) {
    $study = CaseStudy::factory()->{$state}()->create();

    $this->actingAs(studyEditor(['case_studies.update', 'case_studies.view']))->get(route('case-studies.edit', $study))
        ->assertRedirect(route('case-studies.show', $study))
        ->assertSessionHas('status', __('case_studies.errors.not_pending_update'));
})->with(['disbursed', 'rejected']);

it('sends an editor without case_studies.view back to where they came from, not to a page that would 403', function () {
    $study = CaseStudy::factory()->disbursed()->create();

    $this->actingAs(studyEditor())->from('/dashboard')->get(route('case-studies.edit', $study))
        ->assertRedirect('/dashboard')
        ->assertSessionHas('status', __('case_studies.errors.not_pending_update'));
});

it('sends an editor without case_studies.view to the dashboard after saving when there is no previous page', function () {
    $study = CaseStudy::factory()->create();

    $this->actingAs(studyEditor())->put(route('case-studies.update', $study), editBody())
        ->assertRedirect(route('dashboard'));
});

it('updates the study and the task title of its snapshot, audits old and new values and bumps the version', function () {
    $study = CaseStudy::factory()->create([
        'task_title' => 'مهمة قديمة',
        'person_snapshot' => ['full_name' => 'اسم تجريبي', 'task_title' => 'مهمة قديمة', 'address' => 'عنوان'],
    ]);
    $before = DataVersion::current();

    $this->actingAs(studyEditor(['case_studies.update', 'case_studies.view']))->put(route('case-studies.update', $study), editBody())
        ->assertRedirect(route('case-studies.show', $study));

    $fresh = $study->fresh();
    expect($fresh->family_size)->toBe(7)
        ->and($fresh->amount)->toBe('250.50')
        ->and($fresh->currency->value)->toBe('ILS')
        ->and($fresh->person_snapshot)->toEqual(['full_name' => 'اسم تجريبي', 'task_title' => 'مهمة جديدة', 'address' => 'عنوان'])
        ->and(DataVersion::current())->toBeGreaterThan($before);

    $entry = Activity::query()->where('log_name', AuditLogName::CaseStudy->value)->where('event', 'updated')->first();
    expect($entry)->not->toBeNull()
        ->and($entry->subject_id)->toBe($study->id)
        ->and(json_encode($entry->attribute_changes))->toContain('family_size')->toContain('250.50');
});

it('does not read the live person: the snapshot keeps the frozen data', function () {
    $study = CaseStudy::factory()->create(['person_snapshot' => ['full_name' => 'الاسم وقت الكتابة']]);
    $study->person->update(['full_name' => 'اسم آخر بعد الكتابة']);

    $this->actingAs(studyEditor())->put(route('case-studies.update', $study), editBody())->assertRedirect();

    expect($study->fresh()->person_snapshot['full_name'])->toBe('الاسم وقت الكتابة');
});

it('clears the rent when the housing type stops being rented', function () {
    $study = CaseStudy::factory()->create(['housing_type' => 'rented', 'rent_amount' => 100, 'rent_currency' => 'USD']);

    $this->actingAs(studyEditor())->put(route('case-studies.update', $study), editBody())->assertRedirect();

    expect($study->fresh()->rent_amount)->toBeNull()->and($study->fresh()->rent_currency)->toBeNull();
});

it('refuses to update a disbursed or a rejected study with an Arabic message', function (string $state) {
    $study = CaseStudy::factory()->{$state}()->create();

    $this->actingAs(studyEditor())->putJson(route('case-studies.update', $study), editBody())
        ->assertUnprocessable()
        ->assertJsonPath('errors.status.0', __('case_studies.errors.not_pending_update'));

    expect($study->fresh()->family_size)->toBe(5)
        ->and(Activity::query()->where('event', 'updated')->count())->toBe(0);
})->with(['disbursed', 'rejected']);

it('validates the study fields with the create rules', function () {
    $study = CaseStudy::factory()->create();

    $this->actingAs(studyEditor())->putJson(route('case-studies.update', $study), editBody(['family_size' => '0', 'amount' => '-1', 'housing_type' => 'rented']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['family_size', 'amount', 'rent_amount', 'rent_currency']);
});

it('accepts Arabic-Indic digits in the numbers', function () {
    $study = CaseStudy::factory()->create();

    $this->actingAs(studyEditor())->put(route('case-studies.update', $study), editBody(['family_size' => '٩', 'amount' => '١٢٠']))->assertRedirect();

    expect($study->fresh()->family_size)->toBe(9)->and($study->fresh()->amount)->toBe('120.00');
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
