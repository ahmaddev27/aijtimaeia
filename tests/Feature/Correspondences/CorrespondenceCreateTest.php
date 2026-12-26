<?php

use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Models\Correspondence;
use App\Models\Governorate;
use App\Models\PersonRole;
use App\Services\OutgoingNumberService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CorrespondenceHelpers as Corr;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    Corr::recipient();
});
afterEach(fn () => FakeViteManifest::remove());

function postCorrespondence(mixed $test, mixed $user, array $body)
{
    return $test->actingAs($user)->post(route('correspondences.store'), $body);
}

it('creates an individual correspondence and lands on its page', function () {
    $governorate = Governorate::factory()->create();
    $study = Corr::study($governorate, state: ['case_description' => 'يعاني من مرض مزمن.']);

    $response = postCorrespondence($this, Corr::user(), ['kind' => 'individual', 'study_ids' => [$study->id]]);

    $letter = Correspondence::query()->sole();
    $response->assertRedirect(route('correspondences.edit', $letter->id))->assertSessionHas('status')->assertSessionMissing('print');
    expect($letter->reason)->toBe('مرض مزمن')
        ->and($letter->total_amount)->toBe('300.00')
        ->and($letter->currency)->toBe(Currency::Ils)
        ->and($letter->studies_count)->toBe(1);
});

it('stores the study\'s own role, else the registry\'s, on each line', function () {
    $governorate = Governorate::factory()->create();
    $own = Corr::study($governorate, state: ['person_snapshot' => ['full_name' => 'اسم تجريبي', 'gender' => 'male', 'task_title' => 'صفة الدراسة']]);
    $registry = Corr::study($governorate);
    $none = Corr::study($governorate);
    PersonRole::factory()->create(['person_id' => $own->person_id, 'title' => 'صفة أخرى']);
    PersonRole::factory()->create(['person_id' => $registry->person_id, 'title' => 'صفة السجل']);

    postCorrespondence($this, Corr::user(), ['kind' => 'group', 'study_ids' => [$own->id, $registry->id, $none->id]])->assertSessionHasNoErrors();

    expect(DB::table('correspondence_case_studies')->orderBy('case_study_id')->pluck('task')->all())
        ->toBe(['صفة الدراسة', 'صفة السجل', null]);
});

it('stores no id number that is too long for the line', function () {
    $study = Corr::study(state: ['person_snapshot' => ['full_name' => 'اسم تجريبي', 'national_id' => str_repeat('x', 25), 'gender' => 'male']]);

    postCorrespondence($this, Corr::user(), ['kind' => 'individual', 'study_ids' => [$study->id]])->assertSessionHasNoErrors();

    expect(DB::table('correspondence_case_studies')->value('national_id'))->toBe('');
});

it('takes the reason from the case description and ignores a reason sent by the client', function () {
    $plain = Corr::study(state: ['case_description' => "أسرة بلا دخل\n ثابت."]);
    $empty = Corr::study(state: ['case_description' => '']);
    $user = Corr::user();

    postCorrespondence($this, $user, ['kind' => 'individual', 'study_ids' => [$plain->id], 'reason' => 'سبب من العميل'])->assertSessionHasNoErrors();
    postCorrespondence($this, $user, ['kind' => 'individual', 'study_ids' => [$empty->id]]);

    expect(Correspondence::query()->orderBy('id')->pluck('reason')->all())
        ->toBe(['الوضع التالي: أسرة بلا دخل ثابت', 'ظروف اقتصادية صعبة']);
});

it('keeps the frozen reason when the description changes later', function () {
    $study = Corr::study(state: ['case_description' => 'يعاني من مرض']);
    postCorrespondence($this, Corr::user(), ['kind' => 'individual', 'study_ids' => [$study->id]]);

    $study->update(['case_description' => 'يعاني من شيء آخر']);

    expect(Correspondence::query()->sole()->reason)->toBe('مرض');
});

it('refuses a second letter for a study, for both kinds, and names the first letter', function () {
    $governorate = Governorate::factory()->create();
    $study = Corr::study($governorate);
    $other = Corr::study($governorate);
    $user = Corr::user();
    postCorrespondence($this, $user, ['kind' => 'individual', 'study_ids' => [$study->id]]);
    $first = Correspondence::query()->sole();
    $number = $first->outgoing_number.'/'.$first->outgoing_year;

    $this->actingAs($user)->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$study->id]])
        ->assertSessionHasErrors('study_ids');
    $this->actingAs($user)->post(route('correspondences.store'), ['kind' => 'group', 'study_ids' => [$study->id, $other->id]])
        ->assertSessionHasErrors('study_ids');

    expect(session('errors')->first('study_ids'))->toContain($number)
        ->and(Correspondence::query()->count())->toBe(1);
});

it('allows a new letter after the disbursement was reverted and repeated', function () {
    $study = Corr::study();
    $user = Corr::user();
    postCorrespondence($this, $user, ['kind' => 'individual', 'study_ids' => [$study->id]]);
    $study->update(['disbursed_at' => now()->addMinute()]);

    postCorrespondence($this, $user, ['kind' => 'individual', 'study_ids' => [$study->id]])->assertSessionHasNoErrors();

    expect(Correspondence::query()->count())->toBe(2);
});

it('refuses to create a letter while the recipient is unset or still the default', function (string $name) {
    Corr::recipient($name);
    $study = Corr::study();

    postCorrespondence($this, Corr::user(), ['kind' => 'individual', 'study_ids' => [$study->id]])
        ->assertSessionHasErrors(['study_ids' => __('correspondences.errors.recipient_unset')]);
    expect(Correspondence::query()->count())->toBe(0);
})->with(['empty' => [''], 'default' => ['المرسل إليه']]);

it('counts a study once when its id is sent twice', function () {
    $study = Corr::study();

    postCorrespondence($this, Corr::user(), ['kind' => 'individual', 'study_ids' => [$study->id, $study->id]])->assertRedirect();

    expect(Correspondence::query()->sole()->studies_count)->toBe(1);
});

it('refuses a soft-deleted study', function () {
    $governorate = Governorate::factory()->create();
    $kept = Corr::study($governorate);
    $deleted = Corr::study($governorate);
    $deleted->delete();

    postCorrespondence($this, Corr::user(), ['kind' => 'group', 'study_ids' => [$kept->id, $deleted->id]])
        ->assertSessionHasErrors(['study_ids' => __('correspondences.errors.unavailable')]);
});

it('creates one group letter for studies of several governorates, with no governorate on it', function () {
    $governorate = Governorate::factory()->create();
    $first = Corr::study($governorate);
    $second = Corr::study($governorate);
    $stranger = Corr::study(Governorate::factory()->create());

    postCorrespondence($this, Corr::user(), ['kind' => 'group', 'study_ids' => [$first->id, $second->id, $stranger->id]])->assertRedirect();

    $letter = Correspondence::query()->sole();
    expect($letter->governorate_id)->toBeNull()
        ->and($letter->governorate_name)->toBeNull()
        ->and($letter->studies_count)->toBe(3)
        ->and($letter->total_amount)->toBe('900.00');
});

it('adds fractions exactly', function () {
    $governorate = Governorate::factory()->create();
    $first = Corr::study($governorate, '0.10');
    $second = Corr::study($governorate, '0.20');

    postCorrespondence($this, Corr::user(), ['kind' => 'group', 'study_ids' => [$first->id, $second->id]]);

    expect(Correspondence::query()->sole()->total_amount)->toBe('0.30');
});

it('answers 429 to the 121st print request of a user within a minute', function () {
    $this->actingAs(Corr::user());

    foreach (range(1, 120) as $_) {
        $this->get(route('correspondences.pdf', 999999))->assertNotFound();
    }

    $this->get(route('correspondences.pdf', 999999))->assertStatus(429);
});

it('creates a group with a total per currency and keeps the amounts of each study', function () {
    $governorate = Governorate::factory()->create();
    $first = Corr::study($governorate, '100.50');
    $second = Corr::study($governorate, '200.25');

    postCorrespondence($this, Corr::user(), ['kind' => 'group', 'study_ids' => [$first->id, $second->id]])->assertRedirect();

    $letter = Correspondence::query()->sole();
    expect($letter->total_amount)->toBe('300.75')
        ->and($letter->governorate_id)->toBe($governorate->id)
        ->and($letter->reason)->toBeNull()
        ->and($letter->studies_count)->toBe(2);
});

it('keeps the governorate of a group whose studies share one', function () {
    $governorate = Governorate::factory()->create();
    $first = Corr::study($governorate);
    $second = Corr::study($governorate);

    postCorrespondence($this, Corr::user(), ['kind' => 'group', 'study_ids' => [$first->id, $second->id]])->assertRedirect();

    expect(Correspondence::query()->sole()->governorate_id)->toBe($governorate->id);
});

it('refuses an individual letter whose sent governorate differs from the study', function () {
    $study = Corr::study(Governorate::factory()->create());

    postCorrespondence($this, Corr::user(), ['kind' => 'individual', 'study_ids' => [$study->id], 'governorate_id' => Governorate::factory()->create()->id])
        ->assertSessionHasErrors(['study_ids' => __('correspondences.errors.mixed_governorates')]);
    expect(Correspondence::query()->count())->toBe(0);
});

it('takes up to 200 studies in a group and refuses 201', function () {
    $user = Corr::user();
    $over = array_fill(0, 201, 1);

    postCorrespondence($this, $user, ['kind' => 'group', 'study_ids' => $over])
        ->assertSessionHasErrors(['study_ids' => __('correspondences.errors.too_many', ['max' => 200])]);
});

it('rejects a group with two currencies', function () {
    $governorate = Governorate::factory()->create();
    $first = Corr::study($governorate, '100.00', Currency::Ils);
    $second = Corr::study($governorate, '100.00', Currency::Usd);

    postCorrespondence($this, Corr::user(), ['kind' => 'group', 'study_ids' => [$first->id, $second->id]])
        ->assertSessionHasErrors(['study_ids' => __('correspondences.errors.mixed_currencies')]);
});

it('rejects a study that is not disbursed, rejected or without an amount', function (array $state) {
    $governorate = Governorate::factory()->create();
    $eligible = Corr::study($governorate);
    $refused = Corr::study($governorate, state: $state);

    postCorrespondence($this, Corr::user(), ['kind' => 'group', 'study_ids' => [$eligible->id, $refused->id]])
        ->assertSessionHasErrors(['study_ids' => __('correspondences.errors.unavailable')]);
    expect(Correspondence::query()->count())->toBe(0);
})->with([
    'pending' => [['status' => CaseStudyStatus::Pending, 'disbursed_at' => null]],
    'rejected' => [['status' => CaseStudyStatus::Rejected]],
    'no amount' => [['amount' => null, 'currency' => null]],
]);

it('rejects a wrong number of studies for the kind', function (string $kind, int $count, string $error) {
    $ids = collect(range(1, $count))->map(fn () => Corr::study()->id)->all();

    postCorrespondence($this, Corr::user(), ['kind' => $kind, 'study_ids' => $ids])
        ->assertSessionHasErrors(['study_ids' => __('correspondences.errors.'.$error)]);
})->with([
    'individual with two' => ['individual', 2, 'individual_one'],
    'group with one' => ['group', 1, 'group_min'],
]);

it('refuses an individual letter for a study with no recorded gender', function () {
    $study = Corr::study();
    $snapshot = $study->person_snapshot;
    unset($snapshot['gender']);
    $study->forceFill(['person_snapshot' => $snapshot])->save();

    postCorrespondence($this, Corr::user(), ['kind' => 'individual', 'study_ids' => [$study->id]])
        ->assertSessionHasErrors(['study_ids' => __('correspondences.errors.gender_missing')]);
});

it('takes its outgoing number from the sequence the case studies use', function () {
    $numbers = app(OutgoingNumberService::class);
    $before = $numbers->next(now());
    $study = Corr::study();

    postCorrespondence($this, Corr::user(), ['kind' => 'individual', 'study_ids' => [$study->id]]);
    $after = $numbers->next(now());

    $letter = Correspondence::query()->sole();
    expect($letter->outgoing_number)->toBe($before->number + 1)
        ->and($after->number)->toBe($letter->outgoing_number + 1);
});

it('gives two letters two different numbers', function () {
    $user = Corr::user();
    postCorrespondence($this, $user, ['kind' => 'individual', 'study_ids' => [Corr::study()->id]]);
    postCorrespondence($this, $user, ['kind' => 'individual', 'study_ids' => [Corr::study()->id]]);

    expect(Correspondence::query()->pluck('outgoing_number')->unique()->count())->toBe(2);
});

it('writes an audit entry for the creation', function () {
    $study = Corr::study();

    postCorrespondence($this, Corr::user(), ['kind' => 'individual', 'study_ids' => [$study->id]]);

    $letter = Correspondence::query()->sole();
    expect(Activity::query()->where('subject_type', $letter->getMorphClass())->where('subject_id', $letter->id)->count())->toBe(1);
});

it('snapshots the recipient and the signatory at creation', function () {
    app(SettingsService::class)->update([
        SettingsService::RECIPIENT_NAME => 'مستلم تجريبي',
        SettingsService::RECIPIENT_TITLE => 'منصب تجريبي',
        SettingsService::SIGNATORY_NAME => 'موقع تجريبي',
    ], null);
    $study = Corr::study();

    postCorrespondence($this, Corr::user(), ['kind' => 'individual', 'study_ids' => [$study->id]]);

    $letter = Correspondence::query()->sole();
    expect([$letter->recipient_name, $letter->recipient_title, $letter->signatory_name])
        ->toBe(['مستلم تجريبي', 'منصب تجريبي', 'موقع تجريبي']);
});

it('answers 403 on every route without the permission', function (string $method, string $route, array $params) {
    $user = Corr::user(['case_studies.view']);

    $this->actingAs($user)->call($method, route($route, $params))->assertForbidden();
})->with([
    ['GET', 'correspondences.index', []],
    ['GET', 'correspondences.create', []],
    ['POST', 'correspondences.store', []],
    ['GET', 'correspondences.pdf', ['correspondence' => 1]],
    ['GET', 'correspondences.edit', ['correspondence' => 1]],
    ['PUT', 'correspondences.update', ['correspondence' => 1]],
]);

it('lets a viewer list but not create', function () {
    $viewer = Corr::user(['correspondences.view']);

    $this->actingAs($viewer)->get(route('correspondences.index'))->assertOk();
    $this->flushSession();
    $this->actingAs($viewer)->get(route('correspondences.create'))->assertForbidden();
});
