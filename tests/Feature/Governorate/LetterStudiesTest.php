<?php

use App\Enums\CaseStudySenderType;
use App\Enums\CaseStudyStatus;
use App\Enums\DataReviewType;
use App\Enums\Gender;
use App\Enums\HousingType;
use App\Enums\MaritalStatus;
use App\Enums\MemberRequestSource;
use App\Enums\MemberRequestStatus;
use App\Models\CaseStudy;
use App\Models\DataReview;
use App\Models\GovernorateLetter;
use App\Models\MemberRequest;
use App\Models\Person;
use App\Repositories\Contracts\DataReviewRepository;
use App\Repositories\Contracts\MemberRequestRepository;
use App\Repositories\Eloquent\EloquentMemberRequestRepository;
use App\Services\CaseStudies\CaseStudyLetterService;
use App\Services\Governorate\GovernorateLetterService;
use App\Services\Governorate\LetterReviewBuilder;
use App\Services\OutgoingNumberService;
use App\Support\BusinessTime;
use App\Support\DataVersion;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\FakePhone;
use Tests\Support\FakeViteManifest;
use Tests\Support\GovernorateTestKit as Kit;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    IntakeTestKit::useKey();
});
afterEach(fn () => FakeViteManifest::remove());

/** An approved request whose person is in the registry with the same name, phone and gender (no difference). */
function sameAsRegistry(int $governorateId, array $attributes = []): MemberRequest
{
    $person = Person::factory()->create(['governorate_id' => $governorateId, 'gender' => Gender::Male, 'phone_primary' => FakePhone::local()]);

    return MemberRequest::factory()->create([
        'governorate_id' => $governorateId, 'person_id' => $person->id, 'status' => MemberRequestStatus::Approved,
        'full_name' => $person->full_name, 'gender' => Gender::Male, 'phone_primary' => $person->phone_primary, ...$attributes,
    ]);
}

/** The case-study series of this year set to a known value, whatever an earlier suite left behind. */
function seriesAt(int $last): int
{
    $year = BusinessTime::fromUtc(CarbonImmutable::now())->year;
    DB::table('document_sequences')->updateOrInsert(['name' => OutgoingNumberService::SEQUENCE, 'year' => $year], ['last_number' => $last, 'created_at' => now(), 'updated_at' => now()]);

    return $year;
}

function seriesLast(): int
{
    return (int) DB::table('document_sequences')->where('name', OutgoingNumberService::SEQUENCE)->value('last_number');
}

it('makes a pending study of every request of the sent letter, in the same send', function () {
    $account = Kit::account();
    $one = sameAsRegistry($account->governorate_id, ['family_size' => 6, 'housing_type' => HousingType::Rented, 'rent_amount' => '150.00', 'rent_currency' => 'USD', 'case_description' => 'وصف أول', 'task_title' => 'مهمة أولى']);
    $two = sameAsRegistry($account->governorate_id, ['family_size' => 3, 'case_description' => 'وصف ثانٍ']);

    $letter = app(GovernorateLetterService::class)->send($account, [$one->id, $two->id], null, Kit::proposals(2));

    $studies = CaseStudy::query()->orderBy('outgoing_number')->get();
    expect($studies)->toHaveCount(2)
        ->and($studies[0]->outgoing_number + 1)->toBe($studies[1]->outgoing_number)
        ->and($studies->every(fn (CaseStudy $s): bool => $s->status === CaseStudyStatus::Pending && $s->amount === null && $s->currency === null))->toBeTrue()
        ->and($studies[0]->person_id)->toBe($one->person_id)
        ->and($studies[0]->family_size)->toBe(6)
        ->and($studies[0]->housing_type)->toBe(HousingType::Rented)
        ->and($studies[0]->rent_amount)->toBe('150.00')
        ->and($studies[0]->rent_currency->value)->toBe('USD')
        ->and($studies[0]->task_title)->toBe('مهمة أولى')
        ->and($studies[0]->case_description)->toBe('وصف أول')
        ->and($studies[0]->person_snapshot['full_name'])->toBe($one->full_name)
        ->and($studies[0]->created_by)->toBe($account->id);

    $one->refresh();
    expect($one->case_study_id)->toBe($studies[0]->id)->and($one->processed_at)->not->toBeNull()->and($one->letter_id)->toBe($letter->id)
        ->and($two->fresh()->case_study_id)->toBe($studies[1]->id);
});

it('names the governorate that sent the letter as the sender of the study', function () {
    $account = Kit::account();
    $request = sameAsRegistry($account->governorate_id);

    $letter = app(GovernorateLetterService::class)->send($account, [$request->id], null, Kit::proposals(1));

    $study = CaseStudy::query()->sole();
    expect($study->sender_type)->toBe(CaseStudySenderType::Other)
        ->and($study->sender_name)->toBe($letter->governorate_name)
        ->and($study->sender_governorate_id)->toBe($account->governorate_id)
        ->and($study->senderGovernorate->id)->toBe($account->governorate_id)
        ->and($request->fresh()->caseStudy->is($study))->toBeTrue();
});

it('takes the outgoing numbers from the case-study series, after the numbers that were already given', function () {
    $account = Kit::account();
    seriesAt(40);
    $requests = [sameAsRegistry($account->governorate_id)->id, sameAsRegistry($account->governorate_id)->id];

    app(GovernorateLetterService::class)->send($account, $requests, null, Kit::proposals(count($requests)));

    expect(CaseStudy::query()->orderBy('outgoing_number')->pluck('outgoing_number')->all())->toBe([41, 42])
        ->and(seriesLast())->toBe(42);
});

it('never changes the registry, and sends each difference to the data reviews', function () {
    $account = Kit::account();
    $request = sameAsRegistry($account->governorate_id, ['full_name' => 'اسم مختلف تماماً', 'gender' => Gender::Female, 'phone_primary' => FakePhone::local(), 'address' => 'عنوان مختلف']);
    $before = Person::query()->findOrFail($request->person_id)->only(['full_name', 'gender', 'phone_primary', 'address']);

    app(GovernorateLetterService::class)->send($account, [$request->id], null, Kit::proposals(1));

    expect(Person::query()->findOrFail($request->person_id)->only(['full_name', 'gender', 'phone_primary', 'address']))->toBe($before);
    $reviews = DataReview::query()->where('person_id', $request->person_id)->get();
    expect($reviews->pluck('type')->map->value->all())->toEqualCanonicalizing([DataReviewType::NameConflict->value, DataReviewType::PhoneConflict->value, DataReviewType::GenderConflict->value])
        ->and($reviews->firstWhere('field', 'full_name')->incoming_value)->toBe('اسم مختلف تماماً');
});

it('keeps in the study what the request says and the registry lacks, so its letter prints', function () {
    $account = Kit::account();
    $phone = FakePhone::local();
    $person = Person::factory()->create(['governorate_id' => $account->governorate_id, 'gender' => null, 'birth_date' => null, 'marital_status' => null, 'address' => null, 'phone_primary' => null]);
    $request = MemberRequest::factory()->create([
        'governorate_id' => $account->governorate_id, 'person_id' => $person->id, 'status' => MemberRequestStatus::Approved, 'full_name' => $person->full_name,
        'gender' => Gender::Female, 'birth_date' => '1990-05-20', 'marital_status' => MaritalStatus::Widowed, 'address' => 'عنوان من الطلب', 'phone_primary' => $phone,
    ]);

    app(GovernorateLetterService::class)->send($account, [$request->id], null, Kit::proposals(1));

    $study = CaseStudy::query()->sole();
    expect($study->person_snapshot)->toMatchArray(['gender' => 'female', 'birth_date' => '1990-05-20', 'marital_status' => 'widowed', 'address' => 'عنوان من الطلب', 'phone_primary' => $phone])
        ->and(app(CaseStudyLetterService::class)->data($study)->gender)->toBe(Gender::Female)
        ->and($person->fresh()->only(['gender', 'birth_date', 'marital_status', 'address', 'phone_primary']))->each->toBeNull()
        ->and(DataReview::query()->where('person_id', $person->id)->count())->toBe(0);
});

it('prints the registry value when the request says something else', function () {
    $account = Kit::account();
    $request = sameAsRegistry($account->governorate_id, ['gender' => Gender::Female]);

    app(GovernorateLetterService::class)->send($account, [$request->id], null, Kit::proposals(1));

    expect(CaseStudy::query()->sole()->person_snapshot['gender'])->toBe(Gender::Male->value);
});

it('opens no review when the request agrees with the registry', function () {
    $account = Kit::account();
    $request = sameAsRegistry($account->governorate_id);

    app(GovernorateLetterService::class)->send($account, [$request->id], null, Kit::proposals(1));

    expect(DataReview::query()->where('person_id', $request->person_id)->count())->toBe(0);
});

it('treats a case the governorate added itself like any other request of the letter', function () {
    $account = Kit::account();
    $person = Person::factory()->create(['governorate_id' => $account->governorate_id]);
    $request = MemberRequest::factory()->added(MemberRequestSource::Manual)->create([
        'governorate_id' => $account->governorate_id, 'person_id' => $person->id, 'full_name' => $person->full_name,
    ]);

    app(GovernorateLetterService::class)->send($account, [$request->id], null, Kit::proposals(1));

    $study = CaseStudy::query()->sole();
    expect($study->person_id)->toBe($person->id)->and($request->fresh()->case_study_id)->toBe($study->id)->and($request->fresh()->processed_at)->not->toBeNull();
});

it('saves nothing when a person of the letter is gone, and points at that request', function () {
    $account = Kit::account();
    seriesAt(7);
    $last = seriesLast();
    $good = sameAsRegistry($account->governorate_id);
    $gone = sameAsRegistry($account->governorate_id);
    Person::query()->whereKey($gone->person_id)->delete();

    try {
        app(GovernorateLetterService::class)->send($account, [$good->id, $gone->id], null, Kit::proposals(2));
        $this->fail('The send should have been refused.');
    } catch (ValidationException $e) {
        expect(array_keys($e->errors()))->toContain('request_ids', 'request_ids.1')->not->toContain('request_ids.0')
            ->and($e->errors()['request_ids'][0])->toContain('2');
    }

    expect(GovernorateLetter::query()->count())->toBe(0)->and(CaseStudy::query()->count())->toBe(0)
        ->and($good->fresh()->letter_id)->toBeNull()->and($good->fresh()->case_study_id)->toBeNull()
        ->and(seriesLast())->toBe($last);
});

it('sends one case of a person in a month, whether the other is a study or a request of the same letter', function () {
    $this->travelTo('2026-11-15 09:00:00');
    $account = Kit::account();
    $good = sameAsRegistry($account->governorate_id);
    $busy = sameAsRegistry($account->governorate_id);
    $twin = MemberRequest::factory()->added()->create(['governorate_id' => $account->governorate_id, 'person_id' => $good->person_id]);
    CaseStudy::factory()->create(['person_id' => $busy->person_id, 'letter_date' => '2026-11-01']);
    $this->actingAs($account);

    foreach ([$busy, $twin] as $second) {
        $this->post(route('governorate.letters.store'), Kit::letterInput([$good->id, $second->id]))
            ->assertSessionHasErrors(['request_ids' => __('governorate_letters.send.same_month', ['position' => 2])]);
    }
    expect(GovernorateLetter::query()->count())->toBe(0)->and(CaseStudy::query()->count())->toBe(1);

    $this->travelTo('2026-12-02 09:00:00');
    $this->actingAs($account)->post(route('governorate.letters.store'), Kit::letterInput([$good->id, $busy->id]))->assertSessionHasNoErrors();
    expect(CaseStudy::query()->count())->toBe(3);
});

it('rolls everything back when the send fails after the numbers were reserved', function () {
    $account = Kit::account();
    $request = sameAsRegistry($account->governorate_id);
    seriesAt(40);
    $audit = DB::table('activity_log')->count();
    $failing = Mockery::mock(EloquentMemberRequestRepository::class)->makePartial();
    $failing->shouldReceive('linkStudies')->andThrow(new RuntimeException('boom'));
    app()->instance(MemberRequestRepository::class, $failing);

    expect(fn () => app(GovernorateLetterService::class)->send($account, [$request->id], null, Kit::proposals(1)))->toThrow(RuntimeException::class);

    expect(CaseStudy::query()->count())->toBe(0)->and(GovernorateLetter::query()->count())->toBe(0)
        ->and(seriesLast())->toBe(40)
        ->and(DB::table('activity_log')->count())->toBe($audit)
        ->and(DB::table('data_reviews')->count())->toBe(0)
        ->and($request->fresh()->letter_id)->toBeNull();
});

it('refuses a request of another governorate and makes no study', function () {
    $account = Kit::account();
    $foreign = sameAsRegistry(Kit::account()->governorate_id);

    expect(fn () => app(GovernorateLetterService::class)->send($account, [$foreign->id], null, Kit::proposals(1)))->toThrow(ValidationException::class);

    expect(CaseStudy::query()->count())->toBe(0)->and($foreign->fresh()->case_study_id)->toBeNull();
});

it('keeps the study under the governorate of the letter and flags a person who moved', function () {
    $account = Kit::account();
    $elsewhere = Kit::account();
    $request = sameAsRegistry($account->governorate_id);
    Person::query()->whereKey($request->person_id)->update(['governorate_id' => $elsewhere->governorate_id]);

    $letter = app(GovernorateLetterService::class)->send($account, [$request->id], null, Kit::proposals(1));

    $study = CaseStudy::query()->sole();
    $review = DataReview::query()->where('person_id', $request->person_id)->sole();
    expect($study->governorate_id)->toBe($account->governorate_id)
        ->and($review->type)->toBe(DataReviewType::GovernorateConflict)
        ->and($review->field)->toBe('governorate')
        ->and($review->incoming_value)->toBe($letter->governorate_name)
        ->and(Person::query()->findOrFail($request->person_id)->governorate_id)->toBe($elsewhere->governorate_id);
});

it('writes a created entry per study and a related entry per request with the study id', function () {
    $account = Kit::account();
    $one = sameAsRegistry($account->governorate_id);
    $two = sameAsRegistry($account->governorate_id);
    $this->actingAs($account);

    app(GovernorateLetterService::class)->send($account, [$one->id, $two->id], null, Kit::proposals(2));

    $studies = CaseStudy::query()->orderBy('id')->get();
    $created = Activity::query()->where('log_name', 'case_study')->where('event', 'created')->orderBy('subject_id')->get();
    expect($created->pluck('subject_id')->map(fn ($id): int => (int) $id)->all())->toBe($studies->pluck('id')->all())
        ->and((int) $created[0]->causer_id)->toBe($account->id)
        ->and($created[0]->attribute_changes['attributes']['status'])->toBe('pending')
        ->and($created[0]->description)->toBe('case_study.created');

    $related = Activity::query()->where('log_name', 'intake')->where('event', 'updated')->where('subject_type', (new MemberRequest)->getMorphClass())->orderBy('subject_id')->get();
    expect($related)->toHaveCount(2)
        ->and($related[0]->attribute_changes['attributes']['case_study_id'])->toBe($one->fresh()->case_study_id)
        ->and($related[0]->attribute_changes['old']['case_study_id'])->toBeNull();
});

it('gives two governorates sending in a row distinct, contiguous blocks', function () {
    $a = Kit::account();
    $b = Kit::account();
    $service = app(GovernorateLetterService::class);
    seriesAt(0);

    $service->send($a, [sameAsRegistry($a->governorate_id)->id, sameAsRegistry($a->governorate_id)->id], null, Kit::proposals(2));
    $service->send($b, [sameAsRegistry($b->governorate_id)->id, sameAsRegistry($b->governorate_id)->id, sameAsRegistry($b->governorate_id)->id], null, Kit::proposals(3));

    $numbers = fn (int $governorateId): array => CaseStudy::query()->where('sender_governorate_id', $governorateId)->orderBy('outgoing_number')->pluck('outgoing_number')->all();
    expect($numbers($a->governorate_id))->toBe([1, 2])->and($numbers($b->governorate_id))->toBe([3, 4, 5]);
});

it('keeps the review item key when the same difference is built again, so a retry leaves one item', function () {
    $account = Kit::account();
    $request = sameAsRegistry($account->governorate_id, ['full_name' => 'اسم آخر']);
    $letter = GovernorateLetter::factory()->create(['governorate_id' => $account->governorate_id]);
    $person = Person::query()->findOrFail($request->person_id);
    $build = fn (): array => app(LetterReviewBuilder::class)->rows($letter, collect([$request]), collect([$person->id => $person]));

    expect($build()[0]['review_key'])->toBe($build()[0]['review_key']);
    app(DataReviewRepository::class)->insertOpen($build());
    app(DataReviewRepository::class)->insertOpen($build());

    expect(DataReview::query()->where('person_id', $person->id)->count())->toBe(1);
});

it('does not send a request twice, so no second study is made', function () {
    $account = Kit::account();
    $request = sameAsRegistry($account->governorate_id);
    $service = app(GovernorateLetterService::class);
    $service->send($account, [$request->id], null, Kit::proposals(1));

    expect(fn () => $service->send($account, [$request->id], null, Kit::proposals(1)))->toThrow(ValidationException::class);

    expect(CaseStudy::query()->count())->toBe(1);
});

it('bumps the data version after the send', function () {
    $account = Kit::account();
    $request = sameAsRegistry($account->governorate_id);
    $before = DataVersion::current();

    app(GovernorateLetterService::class)->send($account, [$request->id], null, Kit::proposals(1));

    expect(DataVersion::current())->toBeGreaterThan($before);
});

it('sends a letter of five requests with the same number of queries as a letter of one', function () {
    $account = Kit::account();
    $different = fn (): int => sameAsRegistry($account->governorate_id, ['full_name' => 'اسم مختلف', 'gender' => Gender::Female])->id;
    $count = function (array $ids) use ($account): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(GovernorateLetterService::class)->send($account, $ids, null, Kit::proposals(count($ids)));
        $total = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $total;
    };

    // The first send warms the lookup caches, so the two counted sends compare the work of the letter alone.
    $count([$different()]);
    $single = $count([$different()]);
    $many = $count(array_map($different, range(1, 5)));

    expect($many)->toBe($single);
});

it('shows the requests of a sent letter as processed to the committee', function () {
    $account = Kit::account();
    $request = sameAsRegistry($account->governorate_id);
    $letter = app(GovernorateLetterService::class)->send($account, [$request->id], null, Kit::proposals(1));

    $this->actingAs(AuthorizationHelpers::superAdmin())
        ->get(route('incoming-letters.show', $letter->id))
        ->assertInertia(fn ($page) => $page->where('letter.names.0.processed', true)->where('letter.status', 'finished'));
});
