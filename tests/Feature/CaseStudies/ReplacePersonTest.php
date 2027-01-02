<?php

use App\Enums\AuditLogName;
use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Models\OrgTask;
use App\Models\Person;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\CaseStudyFormInput;
use Tests\Support\EditStudyKit as Edit;
use Tests\Support\FakePhone;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    FakeViteManifest::install();
    app(LookupMapCache::class)->forgetAll();
    $this->travelTo(Edit::local('2026-12-26 10:00:00'));
});
afterEach(fn () => FakeViteManifest::remove());

function replacementPerson(string $name, ?string $task = null, array $state = []): Person
{
    $taskId = $task === null ? null : OrgTask::factory()->create(['name' => $task])->id;
    app(LookupMapCache::class)->forgetAll();

    return Person::factory()->create(['full_name' => $name, 'org_task_id' => $taskId, ...$state]);
}

function replaceStudyPerson(CaseStudy $study, Person $new, ?int $seen = null, array $permissions = Edit::MONEY): TestResponse
{
    return test()->actingAs(Edit::editor($permissions))->put(
        route('case-studies.person.update', $study->id),
        ['person_id' => $new->id, 'seen_person_id' => $seen ?? $study->person_id],
    );
}

it('gives a disbursed study to another person and keeps its payment and governorate', function () {
    $governorate = Governorate::factory()->create();
    $study = Edit::paid('2026-12-20 10:00:00', governorate: $governorate, state: ['family_size' => 7]);
    $new = replacementPerson('اسم تجريبي بديل', 'مهمة بديلة', ['governorate_id' => Governorate::factory()->create()->id, 'phone_primary' => null]);

    replaceStudyPerson($study, $new)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('case-studies.edit', $study->id))
        ->assertSessionHas('status', __('case_study_person.saved'));

    $fresh = $study->fresh();
    expect($fresh->person_id)->toBe($new->id)
        ->and($fresh->governorate_id)->toBe($governorate->id)
        ->and($fresh->task_title)->toBe('مهمة بديلة')
        ->and($fresh->person_snapshot['full_name'])->toBe('اسم تجريبي بديل')
        // Nothing of the previous person completes what the new one lacks.
        ->and($fresh->person_snapshot['phone_primary'])->toBeNull()
        ->and($fresh->person_snapshot['gender'])->toBeNull()
        ->and($fresh->family_size)->toBe(7)
        ->and($fresh->amount)->toBe($study->amount)
        ->and($fresh->outgoing_number)->toBe($study->outgoing_number)
        ->and(Edit::paidAt($study))->toBe(Edit::stored('2026-12-20 10:00:00'));
});

it('moves a pending study to the governorate of the new person', function () {
    $study = CaseStudy::factory()->create();
    $new = replacementPerson('اسم تجريبي بديل', state: ['governorate_id' => Governorate::factory()->create()->id]);

    replaceStudyPerson($study, $new, permissions: ['case_studies.update'])->assertSessionHasNoErrors();

    expect($study->fresh()->governorate_id)->toBe($new->governorate_id)
        ->and($study->fresh()->person_id)->toBe($new->id);
});

it('writes the new person on the letter under the same number', function (bool $group, ?string $gender) {
    $governorate = Governorate::factory()->create();
    $old = replacementPerson('اسم تجريبي أول', 'مهمة أولى');
    $study = Edit::paid('2026-12-20 10:00:00', governorate: $governorate, state: ['person_id' => $old->id]);
    $others = $group ? [Edit::paid('2026-12-20 10:00:00', governorate: $governorate)] : [];
    $letter = Edit::letter(Edit::clerk(), $study, ...$others);
    $new = replacementPerson('اسم تجريبي بديل', 'مهمة بديلة', ['phone_primary' => FakePhone::local(), 'gender' => $gender]);

    replaceStudyPerson($study, $new)
        ->assertSessionHas('status', __('case_study_person.saved_letter', ['letter' => Edit::number($letter)]));

    $line = Edit::line($letter, $study);
    expect($line->full_name)->toBe('اسم تجريبي بديل')
        ->and($line->national_id)->toBe($new->national_id)
        ->and($line->phone)->toBe($new->phone_primary)
        ->and($line->gender)->toBe($gender)
        ->and($line->task)->toBe('مهمة بديلة')
        ->and(Edit::row($letter)['outgoing_number'])->toBe($letter->outgoing_number);
})->with(['individual' => [false, 'female'], 'group' => [true, null]]);

it('keeps a role somebody typed on the letter', function () {
    $study = Edit::paid('2026-12-20 10:00:00', state: ['person_id' => replacementPerson('اسم تجريبي أول', 'مهمة أولى')->id]);
    $letter = Edit::letter(Edit::clerk(), $study);
    DB::table('correspondence_case_studies')->where('correspondence_id', $letter->id)->update(['task' => 'صفة مكتوبة']);

    replaceStudyPerson($study, replacementPerson('اسم تجريبي بديل', 'مهمة بديلة', ['gender' => 'male']))->assertSessionHasNoErrors();

    expect(Edit::line($letter, $study)->task)->toBe('صفة مكتوبة');
});

it('leaves nothing of the previous person on a letter that becomes current again', function () {
    $clerk = Edit::clerk();
    $study = Edit::paid('2026-12-20 10:00:00', state: ['person_id' => replacementPerson('اسم تجريبي أول', 'مهمة أولى')->id]);
    $letter = Edit::letter($clerk, $study);
    $stamp = Edit::row($letter)['updated_at'];
    $this->post(route('disbursements.revert', $study->id), ['reason' => 'سبب التراجع'])->assertSessionHasNoErrors();
    $new = replacementPerson('اسم تجريبي بديل', 'مهمة بديلة', ['phone_primary' => null, 'gender' => 'female']);

    replaceStudyPerson($study, $new)->assertSessionHas('status', __('case_study_person.saved'));

    expect(Edit::row($letter)['updated_at'])->toBe($stamp)
        ->and(Edit::line($letter, $study)->amount)->toBe('100.00');

    $this->actingAs($clerk)
        ->post(route('disbursements.approve', $study->id), ['amount' => '120', 'currency' => 'ILS', 'disbursed_on' => '2026-12-21'])
        ->assertSessionHasNoErrors();

    $line = Edit::line($letter, $study);
    expect($line->full_name)->toBe('اسم تجريبي بديل')
        ->and($line->national_id)->toBe($new->national_id)
        ->and($line->phone)->toBeNull()
        ->and($line->gender)->toBe('female')
        ->and($line->task)->toBe('مهمة بديلة')
        ->and($line->amount)->toBe('120.00');
});

it('refuses a person with no gender for a study with an individual letter', function () {
    $study = Edit::paid('2026-12-20 10:00:00');
    $letter = Edit::letter(Edit::clerk(), $study);
    $before = (array) Edit::line($letter, $study);

    replaceStudyPerson($study, replacementPerson('اسم تجريبي بديل', state: ['gender' => null]))
        ->assertSessionHasErrors(['person_id' => __('case_study_person.errors.gender', ['letter' => Edit::number($letter)])]);

    expect($study->fresh()->person_id)->toBe($study->person_id)
        ->and((array) Edit::line($letter, $study))->toBe($before);
});

it('logs the two person ids and no names, and shows the names on the history screen', function () {
    $old = replacementPerson('اسم تجريبي أول');
    $study = CaseStudy::factory()->create(['person_id' => $old->id]);
    $new = replacementPerson('اسم تجريبي بديل');

    replaceStudyPerson($study, $new)->assertSessionHasNoErrors();

    $entry = Edit::updatedEntry(AuditLogName::CaseStudy->value);
    expect($entry->attribute_changes['old']['person_id'])->toBe($old->id)
        ->and($entry->attribute_changes['attributes']['person_id'])->toBe($new->id)
        ->and(json_encode($entry->attribute_changes, JSON_UNESCAPED_UNICODE))->not->toContain('اسم تجريبي');

    $this->actingAs(CaseStudyFormInput::user(['audit.view']))
        ->get(route('audit.index', ['log_name' => AuditLogName::CaseStudy->value]))
        ->assertOk()
        ->assertInertia(function (Assert $page) use ($old, $new) {
            $changes = collect($page->toArray()['props']['entries']['data'])->flatMap(fn (array $row) => $row['changes']);

            expect($changes->firstWhere('field', __('case_study_person.audit_field')))->toMatchArray([
                'old' => "اسم تجريبي أول (#{$old->id})",
                'new' => "اسم تجريبي بديل (#{$new->id})",
            ]);
        });
});

it('refuses and changes nothing', function (Closure $arrange, string $field, string $reason) {
    $study = CaseStudy::factory()->create(['person_id' => replacementPerson('اسم تجريبي أول')->id]);
    [$new, $seen] = $arrange($study);

    replaceStudyPerson($study, $new, $seen)->assertSessionHasErrors([$field => __("case_study_person.errors.$reason")]);

    expect($study->fresh()->person_id)->toBe($study->person_id);
})->with([
    'the same person' => [fn (CaseStudy $study) => [$study->person, null], 'person_id', 'same'],
    'a person changed meanwhile' => [fn () => [replacementPerson('اسم تجريبي بديل'), 999999], 'person_id', 'changed'],
    'a deleted person' => [fn () => [tap(replacementPerson('اسم تجريبي بديل'))->delete(), null], 'person_id', 'deleted'],
]);

it('refuses a person who already has a study in the month of this one', function () {
    $study = Edit::paid('2026-11-20 10:00:00');
    $new = replacementPerson('اسم تجريبي بديل');
    Edit::paid('2026-11-05 10:00:00', state: ['person_id' => $new->id]);

    replaceStudyPerson($study, $new)
        ->assertSessionHasErrors(['person_id' => __('case_study_create.errors.same_month', ['month' => 'نوفمبر 2026'])]);

    expect($study->fresh()->person_id)->toBe($study->person_id);
});

it('refuses a rejected study', function () {
    $study = CaseStudy::factory()->rejected()->create();

    replaceStudyPerson($study, replacementPerson('اسم تجريبي بديل'))
        ->assertSessionHasErrors(['status' => __('case_study_person.errors.status')]);
});

it('needs the right to change the payment for a disbursed study', function () {
    $study = Edit::paid('2026-12-20 10:00:00');

    replaceStudyPerson($study, replacementPerson('اسم تجريبي بديل'), permissions: ['case_studies.update'])->assertForbidden();

    expect($study->fresh()->person_id)->toBe($study->person_id);
});

it('tells the study page who may replace the person of a disbursed study', function (array $permissions, bool $may) {
    $study = Edit::paid('2026-12-20 10:00:00');

    $this->actingAs(Edit::editor($permissions))
        ->get(route('case-studies.show', $study->id))
        ->assertInertia(fn (Assert $page) => $page->where('can_replace_disbursed', $may));
})->with([
    'with the money permissions' => [Edit::MONEY, true],
    'with editing only' => [['case_studies.view', 'case_studies.update'], false],
]);
