<?php

use App\Enums\CaseStudySenderType;
use App\Enums\CaseStudyStatus;
use App\Enums\DataReviewType;
use App\Enums\Gender;
use App\Enums\HousingType;
use App\Enums\MemberRequestSource;
use App\Enums\MemberRequestStatus;
use App\Models\CaseStudy;
use App\Models\DataReview;
use App\Models\GovernorateLetter;
use App\Models\MemberRequest;
use App\Models\Person;
use App\Services\Governorate\GovernorateLetterService;
use App\Services\OutgoingNumberService;
use App\Support\BusinessTime;
use App\Support\DataVersion;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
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

it('makes a pending study of every request of the sent letter, in the same send', function () {
    $account = Kit::account();
    $one = sameAsRegistry($account->governorate_id, ['family_size' => 6, 'housing_type' => HousingType::Rented, 'rent_amount' => '150.00', 'rent_currency' => 'USD', 'case_description' => 'وصف أول', 'task_title' => 'مهمة أولى']);
    $two = sameAsRegistry($account->governorate_id, ['family_size' => 3, 'case_description' => 'وصف ثانٍ']);

    $letter = app(GovernorateLetterService::class)->send($account, [$one->id, $two->id], null);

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

    $letter = app(GovernorateLetterService::class)->send($account, [$request->id], null);

    $study = CaseStudy::query()->sole();
    expect($study->sender_type)->toBe(CaseStudySenderType::Other)
        ->and($study->sender_name)->toBe($letter->governorate_name)
        ->and($study->sender_governorate_id)->toBe($account->governorate_id)
        ->and($study->senderGovernorate->id)->toBe($account->governorate_id)
        ->and($request->fresh()->caseStudy->is($study))->toBeTrue();
});

it('takes the outgoing numbers from the case-study series, after the numbers that were already given', function () {
    $account = Kit::account();
    $year = BusinessTime::fromUtc(CarbonImmutable::now())->year;
    DB::table('document_sequences')->insert(['name' => OutgoingNumberService::SEQUENCE, 'year' => $year, 'last_number' => 40, 'created_at' => now(), 'updated_at' => now()]);
    $requests = [sameAsRegistry($account->governorate_id)->id, sameAsRegistry($account->governorate_id)->id];

    app(GovernorateLetterService::class)->send($account, $requests, null);

    expect(CaseStudy::query()->orderBy('outgoing_number')->pluck('outgoing_number')->all())->toBe([41, 42])
        ->and((int) DB::table('document_sequences')->where('name', OutgoingNumberService::SEQUENCE)->value('last_number'))->toBe(42);
});

it('never changes the registry, and sends each difference to the data reviews', function () {
    $account = Kit::account();
    $request = sameAsRegistry($account->governorate_id, ['full_name' => 'اسم مختلف تماماً', 'gender' => Gender::Female, 'phone_primary' => FakePhone::local(), 'address' => 'عنوان مختلف']);
    $before = Person::query()->findOrFail($request->person_id)->only(['full_name', 'gender', 'phone_primary', 'address']);

    app(GovernorateLetterService::class)->send($account, [$request->id], null);

    expect(Person::query()->findOrFail($request->person_id)->only(['full_name', 'gender', 'phone_primary', 'address']))->toBe($before);
    $reviews = DataReview::query()->where('person_id', $request->person_id)->get();
    expect($reviews->pluck('type')->map->value->all())->toEqualCanonicalizing([DataReviewType::NameConflict->value, DataReviewType::PhoneConflict->value, DataReviewType::GenderConflict->value])
        ->and($reviews->firstWhere('field', 'full_name')->incoming_value)->toBe('اسم مختلف تماماً');
});

it('opens no review when the request agrees with the registry', function () {
    $account = Kit::account();
    $request = sameAsRegistry($account->governorate_id);

    app(GovernorateLetterService::class)->send($account, [$request->id], null);

    expect(DataReview::query()->where('person_id', $request->person_id)->count())->toBe(0);
});

it('treats a case the governorate added itself like any other request of the letter', function () {
    $account = Kit::account();
    $person = Person::factory()->create(['governorate_id' => $account->governorate_id]);
    $request = MemberRequest::factory()->added(MemberRequestSource::Manual)->create([
        'governorate_id' => $account->governorate_id, 'person_id' => $person->id, 'full_name' => $person->full_name,
    ]);

    app(GovernorateLetterService::class)->send($account, [$request->id], null);

    $study = CaseStudy::query()->sole();
    expect($study->person_id)->toBe($person->id)->and($request->fresh()->case_study_id)->toBe($study->id)->and($request->fresh()->processed_at)->not->toBeNull();
});

it('saves nothing when a request of the letter cannot be sent', function () {
    $account = Kit::account();
    $good = sameAsRegistry($account->governorate_id);
    $gone = sameAsRegistry($account->governorate_id);
    Person::query()->whereKey($gone->person_id)->delete();

    expect(fn () => app(GovernorateLetterService::class)->send($account, [$good->id, $gone->id], null))->toThrow(ValidationException::class);

    expect(GovernorateLetter::query()->count())->toBe(0)->and(CaseStudy::query()->count())->toBe(0)
        ->and($good->fresh()->letter_id)->toBeNull()->and($good->fresh()->case_study_id)->toBeNull()
        ->and(DB::table('document_sequences')->where('name', OutgoingNumberService::SEQUENCE)->count())->toBe(0);
});

it('does not send a request twice, so no second study is made', function () {
    $account = Kit::account();
    $request = sameAsRegistry($account->governorate_id);
    $service = app(GovernorateLetterService::class);
    $service->send($account, [$request->id], null);

    expect(fn () => $service->send($account, [$request->id], null))->toThrow(ValidationException::class);

    expect(CaseStudy::query()->count())->toBe(1);
});

it('bumps the data version after the send', function () {
    $account = Kit::account();
    $request = sameAsRegistry($account->governorate_id);
    $before = DataVersion::current();

    app(GovernorateLetterService::class)->send($account, [$request->id], null);

    expect(DataVersion::current())->toBeGreaterThan($before);
});

it('reads the people and writes the studies in a fixed number of queries however long the letter is', function () {
    $account = Kit::account();
    $count = function (array $ids) use ($account): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(GovernorateLetterService::class)->send($account, $ids, null);
        $sql = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        return [
            count(array_filter($sql, fn (string $q): bool => str_contains($q, 'from `persons`'))),
            count(array_filter($sql, fn (string $q): bool => str_contains($q, '`case_studies`'))),
        ];
    };

    $single = $count([sameAsRegistry($account->governorate_id)->id]);
    $many = $count(array_map(fn (): int => sameAsRegistry($account->governorate_id)->id, range(1, 5)));

    expect($many)->toBe($single);
});

it('shows the requests of a sent letter as processed to the committee', function () {
    $account = Kit::account();
    $request = sameAsRegistry($account->governorate_id);
    $letter = app(GovernorateLetterService::class)->send($account, [$request->id], null);

    $this->actingAs(AuthorizationHelpers::superAdmin())
        ->get(route('incoming-letters.show', $letter->id))
        ->assertInertia(fn ($page) => $page->where('letter.names.0.processed', true)->where('letter.status', 'finished'));
});
