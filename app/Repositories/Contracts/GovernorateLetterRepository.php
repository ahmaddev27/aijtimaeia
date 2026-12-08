<?php

namespace App\Repositories\Contracts;

use App\Models\GovernorateLetter;
use App\Services\Governorate\IncomingLetterFilters;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface GovernorateLetterRepository
{
    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): GovernorateLetter;

    /**
     * One page of a governorate's letters, newest first, without the snapshot.
     *
     * @return LengthAwarePaginator<int, GovernorateLetter>
     */
    public function paginateForGovernorate(int $governorateId, int $perPage): LengthAwarePaginator;

    /**
     * One page of every governorate's letters, newest first, without the snapshot, with the count of requests still to
     * process (`open_requests_count`) so the status can be worked out.
     *
     * @return LengthAwarePaginator<int, GovernorateLetter>
     */
    public function paginateAll(IncomingLetterFilters $filters, int $perPage): LengthAwarePaginator;

    /** The whole letter when it belongs to the governorate; null otherwise. */
    public function findForGovernorate(int $id, int $governorateId): ?GovernorateLetter;

    /** The whole letter, or null. */
    public function find(int $id): ?GovernorateLetter;

    /** The whole letter with the count of requests still to process, or null. */
    public function findWithProgress(int $id): ?GovernorateLetter;

    /** Records the first opening by the committee; true only for the call that did it. */
    public function markOpened(int $id, int $userId): bool;

    /** The letters nobody opened yet. */
    public function unopenedCount(): int;
}
