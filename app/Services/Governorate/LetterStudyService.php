<?php

namespace App\Services\Governorate;

use App\Enums\CaseStudySenderType;
use App\Enums\CaseStudyStatus;
use App\Models\GovernorateLetter;
use App\Models\MemberRequest;
use App\Models\Person;
use App\Models\User;
use App\Repositories\Contracts\CaseStudyRepository;
use App\Repositories\Contracts\DataReviewRepository;
use App\Repositories\Contracts\MemberRequestRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Services\CaseStudies\PersonSnapshotBuilder;
use App\Services\CaseStudyService;
use App\Services\OutgoingNumberService;
use App\Support\BusinessTime;
use App\Support\OutgoingNumber;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Turns every request of a letter that was just sent into a pending case study (#211), in the transaction of the send.
 * The people are read once under a row lock and the outgoing numbers are one block of the case-study series, so the
 * cost does not grow with the letter. Amount and currency stay empty until the disbursement. The registry is never
 * written: a difference from the request opens a review item instead.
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
        private readonly LetterRequestReviews $differences,
        private readonly CaseStudyService $audited,
    ) {}

    /**
     * @param  Collection<int, MemberRequest>  $locked  the letter's requests, locked, in the order that numbers them
     * @return array<int, int> request id => study id
     *
     * @throws ValidationException a person of the letter is no longer in the registry
     */
    public function create(GovernorateLetter $letter, Collection $locked, User $account, CarbonImmutable $moment): array
    {
        $people = $this->people->lockActiveByIds(array_values(array_unique($locked->map(fn (MemberRequest $request): int => (int) $request->person_id)->all())));
        $locked->every(fn (MemberRequest $request): bool => $people->has($request->person_id))
            || throw ValidationException::withMessages(['request_ids' => __('governorate_letters.send.person_missing')]);

        $numbers = $this->numbers->nextBlock($moment, $locked->count());
        $this->studies->insertMany($this->rows($letter, $locked->values(), $people, $numbers, $account, $moment));
        $studyByRequest = $this->linked($locked->values(), $numbers);

        $this->requests->linkStudies($studyByRequest, $moment) === count($studyByRequest)
            || throw ValidationException::withMessages(['request_ids' => __('governorate_letters.send.unavailable')]);
        $this->dataReviews->insertOpen($this->differences->rows($locked, $people));

        return $studyByRequest;
    }

    /**
     * @param  Collection<int, MemberRequest>  $requests
     * @param  Collection<int, Person>  $people
     * @param  list<OutgoingNumber>  $numbers
     * @return list<array<string, mixed>>
     */
    private function rows(GovernorateLetter $letter, Collection $requests, Collection $people, array $numbers, User $account, CarbonImmutable $moment): array
    {
        return $requests->map(fn (MemberRequest $request, int $index): array => $this->row(
            $letter, $request, $people[$request->person_id], $numbers[$index], (int) $account->getKey(), $moment,
        ))->all();
    }

    /** @return array<string, mixed> */
    private function row(GovernorateLetter $letter, MemberRequest $request, Person $person, OutgoingNumber $number, int $accountId, CarbonImmutable $moment): array
    {
        return [
            'person_id' => $person->getKey(),
            'outgoing_number' => $number->number,
            'outgoing_year' => $number->year,
            'letter_date' => BusinessTime::fromUtc($moment)->toDateString(),
            'person_snapshot' => $this->snapshots->build($person, $request->task_title),
            'governorate_id' => $person->governorate_id,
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
            'status' => CaseStudyStatus::Pending->value,
            'created_by' => $accountId,
        ];
    }

    /**
     * Reads the block back (one query), writes each study's created audit entry and pairs it with its request.
     *
     * @param  Collection<int, MemberRequest>  $requests
     * @param  list<OutgoingNumber>  $numbers
     * @return array<int, int> request id => study id
     */
    private function linked(Collection $requests, array $numbers): array
    {
        $created = $this->studies->ofNumberBlock($numbers[0]->year, $numbers[0]->number, $numbers[count($numbers) - 1]->number)->keyBy('outgoing_number');
        $pairs = [];

        foreach ($requests as $index => $request) {
            $study = $created->get($numbers[$index]->number) ?? throw ValidationException::withMessages(['request_ids' => __('governorate_letters.send.unavailable')]);
            $this->audited->recordCreated($study);
            $pairs[(int) $request->getKey()] = (int) $study->getKey();
        }

        return $pairs;
    }
}
