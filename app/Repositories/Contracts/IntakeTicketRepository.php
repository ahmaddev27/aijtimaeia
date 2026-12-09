<?php

namespace App\Repositories\Contracts;

use App\Models\IntakeTicket;
use App\Services\Intake\IntakeTicketFilters;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface IntakeTicketRepository
{
    /** Every ticket of the month counts, whatever became of it. */
    public function countGenerated(int $governorateId, string $period): int;

    /**
     * @param  list<string>  $hashes
     * @return list<string> those held by an active ticket: a used, revoked or expired ticket has released its number
     */
    public function takenActiveHashes(array $hashes): array;

    /** @param  list<array<string, mixed>>  $rows */
    public function insertMany(array $rows): void;

    /** @return array<int, array{generated: int, used: int, active: int, expired: int, revoked: int}> by governorate id */
    public function statsFor(string $period, CarbonInterface $now): array;

    /**
     * @param  list<int>  $batchIds
     * @return array<int, array{generated: int, used: int, active: int, expired: int, revoked: int}> by batch id
     */
    public function statsByBatch(array $batchIds, CarbonInterface $now): array;

    /** @return LengthAwarePaginator<int, IntakeTicket> */
    public function paginate(IntakeTicketFilters $filters, CarbonInterface $now, ?string $codeHash): LengthAwarePaginator;

    /**
     * The log export: the tickets of the filters, in id order, read lazily by primary key so memory stays flat.
     *
     * @return iterable<int, IntakeTicket>
     */
    public function logForExport(IntakeTicketFilters $filters, CarbonInterface $now, ?string $codeHash): iterable;

    /** One ticket with the columns the timeline shows; null when it does not exist. */
    public function findForTimeline(int $id): ?IntakeTicket;

    /** A plain read by primary key, no lock: the page that opens the form judges the ticket again with it. */
    public function findById(int $id): ?IntakeTicket;

    public function lockById(int $id): IntakeTicket;

    /** A locked read of a row that never exists, so a miss spends the same kind of database time as a counted failure. */
    public function lockNothing(): void;

    /** The admin search by number: any ticket, whatever became of it (`code_hmac`). */
    public function findByHash(string $hash): ?IntakeTicket;

    /** The lookup that must find an active ticket (`active_code_hmac`); the caller still checks `expires_at`. */
    public function findActiveByHash(string $hash): ?IntakeTicket;

    /**
     * Frees the numbers of tickets that expired, one transaction per chunk.
     *
     * @return int how many tickets released their number
     */
    public function releaseExpiredCodes(CarbonInterface $now, int $chunk): int;

    public function save(IntakeTicket $ticket): void;

    /** @return int how many were revoked */
    public function revokeActive(int $governorateId, string $period, int $revokedBy, CarbonInterface $now): int;

    /** @return iterable<int, IntakeTicket> the active, unexpired tickets, oldest first */
    public function activeForExport(int $governorateId, string $period, CarbonInterface $now): iterable;
}
