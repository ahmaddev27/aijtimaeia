<?php

use App\Enums\CaseStudyStatus;
use App\Enums\Gender;
use App\Models\CaseStudy;
use App\Models\Person;
use App\Models\User;
use App\Support\BusinessTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CaseStudyFormInput as Form;
use Tests\Support\EditStudyKit as Edit;

uses(RefreshDatabase::class);

// Part A of the dates work: the user picks the day of a new study and the day of a payment.
beforeEach(fn () => $this->travelTo(Edit::local('2026-12-26 10:00:00')));

/** @return array<string, mixed> the create form of a person who has nothing left to fill */
function datedStudyBody(array $study = []): array
{
    $person = Person::factory()->create(['gender' => Gender::Male, 'marital_status' => 'married']);

    return Form::body($person->id, ['full_name' => $person->full_name], $study);
}

/** A study of 05-12 whose letter was made on 10-12 and whose payment was then reverted. */
function revertedStudyWithLetter(User $clerk): array
{
    test()->travelTo(Edit::local('2026-12-10 10:00:00'));
    $study = Edit::paid('2026-12-10 09:00:00');
    $letter = Edit::letter($clerk, $study);
    test()->post(route('disbursements.revert', $study->id), ['reason' => 'سبب التراجع'])->assertSessionHasNoErrors();
    test()->travelTo(Edit::local('2026-12-26 10:00:00'));

    return [$study, $letter];
}

it('stores a study of an earlier day with that day, its year number and the real time of entry', function (string $route) {
    $user = Form::user(['case_studies.create', 'case_studies.view', 'persons.update']);

    $this->actingAs($user)->post(route($route), datedStudyBody(['study_date' => '2025-11-03']))
        ->assertSessionHasNoErrors();

    $study = CaseStudy::query()->firstOrFail();
    expect($study->created_at->toDateTimeString())->toBe(Edit::stored('2025-11-03 12:00:00'))
        ->and($study->updated_at->toDateTimeString())->toBe(Edit::stored('2026-12-26 10:00:00'))
        ->and($study->letter_date->toDateString())->toBe('2025-11-03')
        ->and($study->outgoing_year)->toBe(2025)
        ->and($study->outgoing_number)->toBe(1)
        ->and(Activity::query()->where('log_name', 'case_study')->where('event', 'created')->sole()->created_at->toDateTimeString())
        ->toBe(Edit::stored('2026-12-26 10:00:00'));
})->with(['case-studies.store', 'case-studies.store-with-update']);

it('keeps the present moment for today, sent or not', function (array $extra) {
    $this->actingAs(Form::user(['case_studies.create', 'case_studies.view']))
        ->post(route('case-studies.store'), datedStudyBody($extra))->assertSessionHasNoErrors();

    $study = CaseStudy::query()->firstOrFail();
    expect($study->created_at->toDateTimeString())->toBe(Edit::stored('2026-12-26 10:00:00'))
        ->and($study->letter_date->toDateString())->toBe(BusinessTime::today()->toDateString());
})->with([
    'not sent' => [[]],
    'empty' => [['study_date' => '']],
    'today' => [['study_date' => '2026-12-26']],
]);

it('accepts the first day after the limit', function () {
    $this->actingAs(Form::user(['case_studies.create', 'case_studies.view']))
        ->post(route('case-studies.store'), datedStudyBody(['study_date' => '2000-01-02']))
        ->assertSessionHasNoErrors();

    expect(CaseStudy::query()->firstOrFail()->outgoing_year)->toBe(2000);
});

it('refuses a study day that is in the future, too old or not a date', function (string $day) {
    $this->actingAs(Form::user(['case_studies.create', 'case_studies.view']))
        ->postJson(route('case-studies.store'), datedStudyBody(['study_date' => $day]))
        ->assertUnprocessable()->assertJsonValidationErrors('study_date');

    expect(CaseStudy::query()->count())->toBe(0);
})->with(['2026-12-27', '2000-01-01', '05-03']);

it('does not let a picked day replace the create permission', function () {
    $this->actingAs(Form::user(['case_studies.view']))
        ->post(route('case-studies.store'), datedStudyBody(['study_date' => '2026-12-01']))
        ->assertForbidden();
});

it('stores the picked day of a payment, and the present moment without one', function (array $extra, string $stored) {
    $study = CaseStudy::factory()->create();

    $this->actingAs(Edit::clerk())
        ->post(route('disbursements.approve', $study->id), ['amount' => '100', 'currency' => 'ILS'] + $extra)
        ->assertSessionHasNoErrors();

    expect(Edit::paidAt($study))->toBe(Edit::stored($stored));
})->with([
    'an earlier month' => [['disbursed_on' => '2026-11-15'], '2026-11-15 12:00:00'],
    'today' => [['disbursed_on' => '2026-12-26'], '2026-12-26 10:00:00'],
    'not sent' => [[], '2026-12-26 10:00:00'],
]);

it('refuses a payment day that is in the future, too old or not a date', function (string $day) {
    $study = CaseStudy::factory()->create();

    $this->actingAs(Edit::clerk())
        ->postJson(route('disbursements.approve', $study->id), ['amount' => '100', 'currency' => 'ILS', 'disbursed_on' => $day])
        ->assertUnprocessable()->assertJsonValidationErrors('disbursed_on');

    expect($study->fresh()->status)->toBe(CaseStudyStatus::Pending);
})->with(['2026-12-27', '2000-01-01', '05-03']);

it('does not let a picked day replace the approve permission', function () {
    $study = CaseStudy::factory()->create();

    $this->actingAs(Form::user(['disbursements.view']))
        ->post(route('disbursements.approve', $study->id), ['amount' => '100', 'currency' => 'ILS', 'disbursed_on' => '2026-12-01'])
        ->assertForbidden();
});

it('brings a letter that a picked day makes current in line with the new payment', function (string $day, string $stored) {
    $clerk = Edit::clerk();
    [$study, $letter] = revertedStudyWithLetter($clerk);

    $this->actingAs($clerk)
        ->post(route('disbursements.approve', $study->id), ['amount' => '150', 'currency' => 'ILS', 'disbursed_on' => $day])
        ->assertSessionHasNoErrors();

    expect(Edit::paidAt($study))->toBe(Edit::stored($stored))
        ->and(Edit::line($letter, $study)->amount)->toBe('150.00')
        ->and(Edit::row($letter)['total_amount'])->toBe('150.00');
})->with([
    'a day before the letter' => ['2026-12-05', '2026-12-05 12:00:00'],
    'the day of the letter, never after it' => ['2026-12-10', '2026-12-10 10:00:00'],
]);

it('leaves the old letter alone when the payment is made today', function () {
    $clerk = Edit::clerk();
    [$study, $letter] = revertedStudyWithLetter($clerk);
    $before = Edit::row($letter);

    $this->actingAs($clerk)
        ->post(route('disbursements.approve', $study->id), ['amount' => '150', 'currency' => 'ILS'])
        ->assertSessionHasNoErrors();

    expect(Edit::row($letter))->toBe($before)
        ->and(Edit::line($letter, $study)->amount)->toBe('100.00');
});

it('refuses a currency that a group letter of the picked day cannot hold, and changes nothing', function () {
    $clerk = Edit::clerk();
    $this->travelTo(Edit::local('2026-12-10 10:00:00'));
    $first = Edit::paid('2026-12-10 09:00:00');
    $letter = Edit::letter($clerk, $first, Edit::paid('2026-12-10 09:00:00'));
    $this->post(route('disbursements.revert', $first->id), ['reason' => 'سبب التراجع'])->assertSessionHasNoErrors();
    $this->travelTo(Edit::local('2026-12-26 10:00:00'));

    $this->actingAs($clerk)
        ->postJson(route('disbursements.approve', $first->id), ['amount' => '40', 'currency' => 'USD', 'disbursed_on' => '2026-12-05'])
        ->assertUnprocessable()->assertJsonValidationErrors('currency');

    expect($first->fresh()->status)->toBe(CaseStudyStatus::Pending)
        ->and(Edit::line($letter, $first)->amount)->toBe('100.00');
});
