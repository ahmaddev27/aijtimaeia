<?php

namespace App\Repositories\Contracts;

use App\Models\ExternalCase;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

interface ExternalCaseRepository
{
    /**
     * A query over the requests the user may reach: every governorate with `external_cases.all_governorates`,
     * otherwise only the user's own governorate, and nothing at all for a user with no governorate. Every list,
     * count and lookup of the section starts from this query. The caller chooses the columns.
     *
     * @return Builder<ExternalCase>
     */
    public function visibleTo(User $user): Builder;

    public function find(int $id): ?ExternalCase;

    /**
     * The request with what the approval card shows (its batch number and the names of creator, disburser and
     * rejecter), in one read plus one small read per relation.
     */
    public function findForDisbursement(int $id): ?ExternalCase;

    /**
     * The request with this outgoing number and year among those the user may reach, loaded like findForDisbursement().
     * A request of another governorate is simply not found. Served by the unique outgoing-number key.
     */
    public function findVisibleByOutgoingNumber(User $user, int $number, int $year): ?ExternalCase;

    /** Re-reads the request under a row lock, so a status change cannot race an edit. */
    public function lockById(int $id): ?ExternalCase;

    /**
     * The person's other requests, newest first. With a user, only the ones that user may reach.
     *
     * @return Collection<int, ExternalCase>
     */
    public function ofPerson(int $personId, ?int $exceptId, int $limit, ?User $visibleTo = null): Collection;

    /** True when the person has at least one request that is not deleted. */
    public function existsForPerson(int $personId): bool;

    /**
     * One page of a governorate's approved requests that are in no batch, oldest first: what the batch screen offers.
     *
     * @return LengthAwarePaginator<int, ExternalCase>
     */
    public function approvedUnbatched(int $governorateId, int $perPage): LengthAwarePaginator;

    /**
     * Re-reads the given requests under a row lock, in id order so two batches never wait on each other in a circle,
     * and keeps only those that are still approved, in no batch and of this governorate.
     *
     * @param  list<int>  $ids
     * @return Collection<int, ExternalCase>
     */
    public function lockApprovedUnbatched(array $ids, int $governorateId): Collection;

    /**
     * Moves the (already locked) requests into the batch in one statement.
     *
     * @param  list<int>  $ids
     */
    public function assignToBatch(array $ids, int $batchId, int $userId): int;

    /**
     * The requests of a batch with what its documents print, in id order. A batch is capped, so this is one small read.
     *
     * @return Collection<int, ExternalCase>
     */
    public function ofBatch(int $batchId): Collection;

    /**
     * Count and total per batch and currency, for the given batches in one grouped read.
     *
     * @param  list<int>  $batchIds
     * @return list<array{batch_id: int, currency: string|null, cases: int, total: string|null}>
     */
    public function totalsForBatches(array $batchIds): array;

    /** Whether the batch still holds a case that is not deleted. */
    public function batchHasCases(int $batchId): bool;

    public function delete(ExternalCase $case): void;

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): ExternalCase;

    /** @param array<string, mixed> $attributes */
    public function update(ExternalCase $case, array $attributes): ExternalCase;
}
