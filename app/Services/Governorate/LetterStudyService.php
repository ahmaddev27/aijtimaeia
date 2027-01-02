<?php

namespace App\Services\Governorate;

use App\Enums\CaseStudySenderType;
use App\Enums\CaseStudyStatus;
use App\Models\CaseStudy;
use App\Models\GovernorateLetter;
use App\Models\MemberRequest;
use App\Models\Person;
use App\Models\User;
use App\Repositories\Contracts\CaseStudyRepository;
use App\Repositories\Contracts\DataReviewRepository;
use App\Repositories\Contracts\MemberRequestRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Services\CaseStudies\PersonSnapshotBuilder;
use App\Services\CaseStudies\StudyMonthGuard;
use App\Services\CaseStudyService;
use App\Services\OutgoingNumberService;
use App\Support\BusinessTime;
use App\Support\OutgoingNumber;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Validation\ValidationException;

/**
 * Turns every request of a letter that was just sent into a pending case study (#211), in the transaction of the send.
 * The people are read once under a row lock and the outgoing numbers are one block of the case-study series, so the
 * cost does not grow with the letter. Amount and currency stay empty until the disbursement; the proposed amount and its
 * currency of the letter are kept beside them (#373). The registry is never written: a difference from the request
 * opens a review item instead, and what the registry lacks (often the gender and the marital status, without which no
 * letter prints) goes from the request into the study's snapshot.
 *
 * The sequence row stays locked until the commit, so everything that does not need the numbers happens before the
 * block is reserved (the people, the checks, the review items), and what follows is a fixed handful of statements,
 * whatever the length of the letter: one insert of the studies, one read of the block, one update of the requests,
 * one insert of the audit entries.
 */
class LetterStudyService
{
    public function __construct(
        private readonly PersonRepository $people,
        private readonly CaseStudyRepository $studies,
        private readonly MemberRequestRepository $requests,
        private readonly DataReviewRepository $dataReviews,
        private readonly OutgoingNumberService $numbers,
        private readonly PersonSnapshotBuilder $snapshots,
        private readonly LetterReviewBuilder $differences,
        private readonly CaseStudyService $audited,
        private readonly StudyMonthGuard $month,
    ) {}

    /**
     * @param  Collection<int, MemberRequest>  $locked  the letter's requests, locked, in the order that numbers them
     * @param  list<int>  $requestIds  the ids as the governorate chose them, to point an error at one of them
     * @param  array<int, array{amount: string, currency: string}>  $proposals  request id => the proposed amount (#373)
     * @return array<int, int> request id => study id
     *
     * @throws ValidationException a person of the letter is no longer in the registry, or already has a study this month
     */
    public function create(GovernorateLetter $letter, Collection $locked, array $requestIds, User $account, CarbonImmutable $moment, array $proposals): array
    {
        $requests = $locked->values();
        $people = $this->people->lockActiveByIds(array_values(array_unique($requests->map(fn (MemberRequest $request): int => (int) $request->person_id)->all())));
        $this->assertPeopleExist($requests, $people, $requestIds);
        $this->assertOncePerMonth($requests, $requestIds, BusinessTime::fromUtc($moment)->toDateString());
        $this->dataReviews->insertOpen($this->differences->rows($letter, $requests, $people));

        $numbers = $this->numbers->nextBlock($moment, $requests->count());
        $this->studies->insertMany($this->rows($letter, $requests, $people, $numbers, $account, $moment, $proposals));
        $created = $this->studies->ofNumberBlock($numbers[0]->year, $numbers[0]->number, $numbers[count($numbers) - 1]->number);
        $studyByRequest = $this->pairs($requests, $numbers, $created->keyBy('outgoing_number'));

        $this->requests->linkStudies($studyByRequest, $moment) === count($studyByRequest)
            || throw ValidationException::withMessages(['request_ids' => __('governorate_letters.send.unavailable')]);
        $this->audited->recordCreatedMany($created);

        return $studyByRequest;
    }

    /**
     * The error names the first request whose person is gone, by its place in the chosen list, so the governorate
     * knows which one to take out of a letter of up to a hundred.
     *
     * @param  Collection<int, MemberRequest>  $requests
     * @param  Collection<int, Person>  $people
     * @param  list<int>  $requestIds
     */
    private function assertPeopleExist(Collection $requests, Collection $people, array $requestIds): void
    {
        $gone = $requests->first(fn (MemberRequest $request): bool => ! $people->has($request->person_id));

        if ($gone !== null) {
            throw $this->refusedAt($gone, $requestIds, 'person_missing');
        }
    }

    /**
     * One study per person per month (owner, 2027-01-02): a study may have been entered since the request was accepted,
     * and one letter may hold two requests of the same person. The people are locked by now.
     *
     * @param  Collection<int, MemberRequest>  $requests
     * @param  list<int>  $requestIds
     */
    private function assertOncePerMonth(Collection $requests, array $requestIds, string $day): void
    {
        $ids = array_values($requests->map(fn (MemberRequest $request): int => (int) $request->person_id)->unique()->all());
        $taken = array_fill_keys($this->month->taken($ids, $day, lock: true), true);

        foreach ($requests as $request) {
            if (isset($taken[(int) $request->person_id])) {
                throw $this->refusedAt($request, $requestIds, 'same_month');
            }
            $taken[(int) $request->person_id] = true;
        }
    }

    /** @param  list<int>  $requestIds */
    private function refusedAt(MemberRequest $request, array $requestIds, string $error): ValidationException
    {
        $index = (int) array_search((int) $request->getKey(), $requestIds, true);
        $message = __('governorate_letters.send.'.$error, ['position' => $index + 1]);

        return ValidationException::withMessages(['request_ids' => $message, 'request_ids.'.$index => $message]);
    }

    /**
     * @param  Collection<int, MemberRequest>  $requests
     * @param  Collection<int, Person>  $people
     * @param  list<OutgoingNumber>  $numbers
     * @param  array<int, array{amount: string, currency: string}>  $proposals
     * @return list<array<string, mixed>>
     */
    private function rows(GovernorateLetter $letter, Collection $requests, Collection $people, array $numbers, User $account, CarbonImmutable $moment, array $proposals): array
    {
        return $requests->map(fn (MemberRequest $request, int $index): array => $this->row(
            $letter, $request, $people[$request->person_id], $numbers[$index], (int) $account->getKey(), $moment, $proposals[(int) $request->getKey()],
        ))->all();
    }

    /**
     * The study sits under the governorate that vouched for the request (the letter's), not under the governorate the
     * registry says the person is in today: a person who moved since the approval is flagged for review instead.
     *
     * @param  array{amount: string, currency: string}  $proposal
     * @return array<string, mixed>
     */
    private function row(GovernorateLetter $letter, MemberRequest $request, Person $person, OutgoingNumber $number, int $accountId, CarbonImmutable $moment, array $proposal): array
    {
        return [
            'person_id' => $person->getKey(),
            'outgoing_number' => $number->number,
            'outgoing_year' => $number->year,
            'letter_date' => BusinessTime::fromUtc($moment)->toDateString(),
            'person_snapshot' => $this->snapshots->build($person, $request->task_title, $request->getAttributes()),
            'governorate_id' => $letter->governorate_id,
            'task_title' => $request->task_title,
            'sender_type' => CaseStudySenderType::Other->value,
            'sender_committee_id' => null,
            'sender_name' => $letter->governorate_name,
            'sender_governorate_id' => $letter->governorate_id,
            'family_size' => $request->family_size,
            'housing_type' => $request->housing_type->value,
            'housing_condition' => $request->housing_condition,
            'rent_amount' => $request->rent_amount,
            'rent_currency' => $request->rent_currency?->value,
            'case_description' => $request->case_description,
            'proposed_amount' => $proposal['amount'],
            'proposed_currency' => $proposal['currency'],
            'status' => CaseStudyStatus::Pending->value,
            'created_by' => $accountId,
        ];
    }

    /**
     * @param  Collection<int, MemberRequest>  $requests
     * @param  list<OutgoingNumber>  $numbers
     * @param  SupportCollection<int|string, CaseStudy>  $byNumber
     * @return array<int, int> request id => study id
     */
    private function pairs(Collection $requests, array $numbers, SupportCollection $byNumber): array
    {
        $pairs = [];

        foreach ($requests as $index => $request) {
            $study = $byNumber->get($numbers[$index]->number) ?? throw ValidationException::withMessages(['request_ids' => __('governorate_letters.send.unavailable')]);
            $pairs[(int) $request->getKey()] = (int) $study->getKey();
        }

        return $pairs;
    }
}
