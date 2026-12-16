<?php

namespace App\Repositories\Contracts;

use App\Models\MemberRequest;
use App\Services\Governorate\MemberRequestFilters;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;

interface MemberRequestRepository
{
    /**
     * Whether the person has a request that came through the public link, in any status: the link takes one request
     * per member, forever (#265). A case the governorate added itself (#263) does not count.
     */
    public function existsForPerson(int $personId): bool;

    /**
     * Of the people, those with an open request: pending, or accepted and in no letter yet. Such a person cannot be
     * added again by the governorate.
     *
     * @param  list<int>  $personIds
     * @return list<int>
     */
    public function personIdsWithOpenRequest(array $personIds): array;

    /**
     * Saves the cases a governorate added in chunks of 1000, one statement each. `search_name` and the timestamps are
     * filled here, because a bulk insert skips the model observer.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function insertAdded(array $rows): void;

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws UniqueConstraintViolationException the person or the ticket already has a request
     */
    public function create(array $attributes): MemberRequest;

    /**
     * One page of a governorate's requests, newest first, only the columns the list shows.
     *
     * @return LengthAwarePaginator<int, MemberRequest>
     */
    public function paginateForGovernorate(int $governorateId, MemberRequestFilters $filters, int $perPage): LengthAwarePaginator;

    /** The request when it belongs to the governorate, with its person's id number and region; null otherwise. */
    public function findForGovernorate(int $id, int $governorateId): ?MemberRequest;

    /** The request when it belongs to the governorate, under a row lock (inside a transaction); null otherwise. */
    public function lockForGovernorate(int $id, int $governorateId): ?MemberRequest;

    /**
     * One page of the approved requests of the governorate that are in no letter, newest first, only what the selection
     * list shows. A search narrows by name with the shared name-search rules.
     *
     * @return LengthAwarePaginator<int, MemberRequest>
     */
    public function approvedUnsent(int $governorateId, ?string $search, int $perPage): LengthAwarePaginator;

    /**
     * Of the ids, the requests of the governorate that are approved and in no letter, under a row lock, with the
     * person's id number and region. Fewer rows than ids means one of them is no longer available.
     *
     * @param  list<int>  $ids
     * @return Collection<int, MemberRequest>
     */
    public function lockApprovedUnsent(array $ids, int $governorateId): Collection;

    /**
     * Ties the requests to the letter in one statement and returns how many it moved.
     *
     * @param  list<int>  $ids
     */
    public function assignToLetter(array $ids, int $letterId): int;

    /**
     * Ties each request to its study and marks it processed, in one statement. Only a request with no study yet is
     * moved. Returns how many it moved.
     *
     * @param  array<int, int>  $studyByRequest  request id => study id
     */
    public function linkStudies(array $studyByRequest, CarbonInterface $processedAt): int;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(MemberRequest $request, array $attributes): MemberRequest;

    /**
     * Which requests of a letter the committee finished: only their ids, `processed_at` and the study each made.
     *
     * @return Collection<int, MemberRequest>
     */
    public function progressOfLetter(int $letterId): Collection;

    /** The request when it travels in the letter, with its person's id number and region; null otherwise. */
    public function findInLetter(int $id, int $letterId): ?MemberRequest;
}
