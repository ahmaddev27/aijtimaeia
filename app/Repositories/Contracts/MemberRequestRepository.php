<?php

namespace App\Repositories\Contracts;

use App\Models\MemberRequest;
use App\Services\Governorate\MemberRequestFilters;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;

interface MemberRequestRepository
{
    /** Whether the person already has a request that counts toward the one request per member rule. */
    public function existsActiveForPerson(int $personId): bool;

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
}
