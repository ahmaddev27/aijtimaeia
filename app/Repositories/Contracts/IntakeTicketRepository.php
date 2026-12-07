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
     * @return list<string> those already taken by a ticket
     */
    public function takenHashes(array $hashes): array;

    /** @param  list<array<string, mixed>>  $rows */
    public function insertMany(array $rows): void;

    /** @return array<int, array{generated: int, used: int, active: int, expired: int, revoked: int}> by governorate id */
    public function statsFor(string $period, CarbonInterface $now): array;

    /** @return LengthAwarePaginator<int, IntakeTicket> */
    public function paginate(IntakeTicketFilters $filters, CarbonInterface $now, ?string $codeHash): LengthAwarePaginator;

    public function lockById(int $id): IntakeTicket;

    public function findByHash(string $hash): ?IntakeTicket;

    public function save(IntakeTicket $ticket): void;

    /** @return int how many were revoked */
    public function revokeActive(int $governorateId, string $period, int $revokedBy, CarbonInterface $now): int;

    /** @return iterable<int, IntakeTicket> the active, unexpired tickets, oldest first */
    public function activeForExport(int $governorateId, string $period, CarbonInterface $now): iterable;
}
