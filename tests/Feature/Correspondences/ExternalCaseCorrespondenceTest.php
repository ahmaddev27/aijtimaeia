<?php

use App\Enums\ExternalCaseStatus;
use App\Models\Correspondence;
use App\Models\ExternalCase;
use App\Models\Governorate;
use App\Models\User;
use App\Services\Correspondences\CorrespondenceDocumentService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\CorrespondenceHelpers as Corr;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    Corr::recipient();
    $this->governorate = Governorate::factory()->create();
});
afterEach(fn () => FakeViteManifest::remove());

/** A disbursed humanitarian case with a person who can be lettered; `$state` overrides any column. */
function letteredCase(Governorate $governorate, array $state = []): ExternalCase
{
    return ExternalCase::factory()->disbursed()->create([
        'governorate_id' => $governorate->id,
        'person_snapshot' => [
            'full_name' => 'اسم تجريبي للحالة',
            'national_id' => FakeNationalId::withChecksum(),
            'phone' => FakePhone::local(),
            'gender' => 'female',
        ],
        'case_description' => 'تعاني من مرض مزمن.',
        ...$state,
    ]);
}

/** May open cases of its governorate and make letters; `$extra` adds permissions. */
function externalLetterUser(Governorate $governorate, string ...$extra): User
{
    return Ext::user(['external_cases.view', 'correspondences.create', ...$extra], $governorate);
}

function askExternalLetter($test, ExternalCase $case, User $user)
{
    return $test->actingAs($user)->post(route('external-cases.correspondence.store', $case));
}

it('makes one individual letter for a disbursed case, from its snapshot, in the shared number series', function () {
    $case = letteredCase($this->governorate);
    $user = externalLetterUser($this->governorate);

    askExternalLetter($this, $case, $user)->assertSessionHasNoErrors();

    $letter = Correspondence::query()->sole();
    $line = DB::table('correspondence_external_cases')->where('correspondence_id', $letter->id)->sole();
    expect($letter->kind->value)->toBe('individual')
        ->and($letter->studies_count)->toBe(1)
        ->and($letter->reason)->toBe('مرض مزمن')
        ->and($letter->governorate_id)->toBe($this->governorate->id)
        ->and($letter->total_amount)->toBe('100.00')
        ->and($letter->created_by)->toBe($user->id)
        ->and($line->external_case_id)->toBe($case->id)
        ->and($line->full_name)->toBe('اسم تجريبي للحالة')
        ->and($line->national_id)->toBe($case->person_snapshot['national_id'])
        ->and($line->phone)->toBe($case->person_snapshot['phone'])
        ->and($line->gender)->toBe('female')
        ->and((string) $line->amount)->toBe('100.00')
        ->and($line->currency)->toBe('USD');
});

it('takes its number from the series the study letters use', function () {
    $study = Corr::study($this->governorate);
    $this->actingAs(Corr::user())->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$study->id]]);
    $case = letteredCase($this->governorate);

    askExternalLetter($this, $case, externalLetterUser($this->governorate));

    $numbers = Correspondence::query()->orderBy('id')->pluck('outgoing_number')->all();
    expect($numbers)->toHaveCount(2)->and($numbers[1])->toBe($numbers[0] + 1);
});

it('lands back on the page that asked, with the print flash and the number', function () {
    $case = letteredCase($this->governorate);
    $list = route('external-cases.index', ['status' => 'disbursed', 'page' => 1]);

    $this->actingAs(externalLetterUser($this->governorate))->from($list)
        ->post(route('external-cases.correspondence.store', $case))
        ->assertRedirect($list)
        ->assertSessionHas('print', Correspondence::query()->sole()->id)
        ->assertSessionHas('status');
});

it('lands on the case page without an acceptable Referer', function (?string $referer) {
    $case = letteredCase($this->governorate);

    $request = $this->actingAs(externalLetterUser($this->governorate));
    $referer === null || $request->from($referer);

    $request->post(route('external-cases.correspondence.store', $case))
        ->assertRedirect(route('external-cases.show', $case));
})->with([
    'none' => [null],
    'another host' => ['https://evil.test/external-cases'],
    'same host, another page' => ['http://localhost/persons'],
]);

it('reprints the letter from its own lines: the person, the amount, no task', function () {
    $case = letteredCase($this->governorate);
    askExternalLetter($this, $case, externalLetterUser($this->governorate));
    $letter = Correspondence::query()->sole();

    $lines = app(CorrespondenceDocumentService::class)->data($letter)->lines;
    expect($lines)->toHaveCount(1)
        ->and($lines[0]->name)->toBe('اسم تجريبي للحالة')
        ->and($lines[0]->task)->toBe('')
        ->and($lines[0]->amount)->toBe('100.00');

    $this->actingAs(Corr::user())->get(route('correspondences.pdf', $letter))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});

it('keeps the reprint the same after the case changes', function () {
    $case = letteredCase($this->governorate);
    askExternalLetter($this, $case, externalLetterUser($this->governorate));
    $letter = Correspondence::query()->sole();

    $case->update(['amount' => '999.00', 'person_snapshot' => ['full_name' => 'اسم آخر', 'gender' => 'male']]);

    $line = app(CorrespondenceDocumentService::class)->data($letter)->lines[0];
    expect($line->name)->toBe('اسم تجريبي للحالة')->and($line->amount)->toBe('100.00');
});

it('lists the letter among the correspondences', function () {
    $case = letteredCase($this->governorate);
    askExternalLetter($this, $case, externalLetterUser($this->governorate));

    $this->actingAs(Corr::user())->get(route('correspondences.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('correspondences.data', 1)->where('correspondences.data.0.studies_count', 1));
});

it('writes an audit entry with ids only', function () {
    $case = letteredCase($this->governorate);
    askExternalLetter($this, $case, externalLetterUser($this->governorate));

    $entry = (string) DB::table('activity_log')->where('log_name', 'correspondence')->latest('id')->value('attribute_changes');
    expect($entry)->toContain('external_case_ids')
        ->and($entry)->not->toContain('اسم تجريبي للحالة')
        ->and($entry)->not->toContain($case->person_snapshot['national_id'])
        ->and($entry)->not->toContain($case->person_snapshot['phone']);
});

it('refuses a case that is not disbursed, whatever its status', function (ExternalCaseStatus $status) {
    $case = letteredCase($this->governorate, ['status' => $status]);

    askExternalLetter($this, $case, externalLetterUser($this->governorate))
        ->assertSessionHasErrors(['external_case' => __('correspondences.errors.external_unavailable')]);

    expect(Correspondence::query()->count())->toBe(0);
})->with([ExternalCaseStatus::GovernorateApproved, ExternalCaseStatus::InBatch, ExternalCaseStatus::Rejected]);

it('prints the second time instead of making another letter, and says which one', function () {
    $case = letteredCase($this->governorate);
    $user = externalLetterUser($this->governorate);
    askExternalLetter($this, $case, $user);
    $letter = Correspondence::query()->sole();

    askExternalLetter($this, $case, $user)->assertSessionHasErrors(['external_case' => __('correspondences.errors.has_external_letter', [
        'case' => $case->outgoing_number.'/'.$case->outgoing_year,
        'letter' => $letter->outgoing_number.'/'.$letter->outgoing_year,
    ])]);

    expect(Correspondence::query()->count())->toBe(1)
        ->and(DB::table('correspondence_external_cases')->count())->toBe(1);
});

it('allows a new letter once the case was disbursed again after the old one', function () {
    $case = letteredCase($this->governorate);
    $user = externalLetterUser($this->governorate);
    askExternalLetter($this, $case, $user);

    $case->update(['disbursed_at' => now()->addHour()]);
    askExternalLetter($this, $case, $user)->assertSessionHasNoErrors();

    expect(Correspondence::query()->count())->toBe(2);
});

it('refuses a case with no recorded gender, and a letter while the recipient is unset', function () {
    $case = letteredCase($this->governorate, ['person_snapshot' => ['full_name' => 'اسم تجريبي', 'national_id' => FakeNationalId::withChecksum()]]);
    $user = externalLetterUser($this->governorate);

    askExternalLetter($this, $case, $user)->assertSessionHasErrors(['external_case' => __('correspondences.errors.gender_missing_case')]);

    $other = letteredCase($this->governorate);
    app(SettingsService::class)->update([SettingsService::RECIPIENT_NAME => ''], null);
    askExternalLetter($this, $other, $user)->assertSessionHasErrors(['external_case' => __('correspondences.errors.recipient_unset')]);

    expect(Correspondence::query()->count())->toBe(0);
});

it('answers 403 without the permission, outside the governorate, and for a user who cannot open cases', function () {
    $case = letteredCase($this->governorate);
    $elsewhere = Governorate::factory()->create();

    askExternalLetter($this, $case, Ext::user(['external_cases.view'], $this->governorate))->assertForbidden();
    askExternalLetter($this, $case, externalLetterUser($elsewhere))->assertForbidden();
    askExternalLetter($this, $case, Ext::user(['correspondences.create'], $this->governorate))->assertForbidden();
    askExternalLetter($this, $case, externalLetterUser($this->governorate, 'external_cases.all_governorates'))->assertSessionHasNoErrors();

    expect(Correspondence::query()->count())->toBe(1);
});

it('answers 404 for a case that does not exist and sends a guest to log in', function () {
    $this->actingAs(externalLetterUser($this->governorate))->post(route('external-cases.correspondence.store', 999999))->assertNotFound();
    auth()->logout();

    $this->post(route('external-cases.correspondence.store', letteredCase($this->governorate)))->assertRedirect(route('login'));
});
