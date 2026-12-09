<?php

namespace App\Repositories\Contracts;

use App\Models\IntakeTicketBatch;
use Carbon\CarbonInterface;

interface IntakeTicketBatchRepository
{
    public function create(int $governorateId, string $period, int $count, int $createdBy): IntakeTicketBatch;

    /**
     * The generations of a month, newest first.
     *
     * @param  list<int>  $governorateIds
     * @return list<array{id: int, governorate_id: int, ticket_count: int, created_by: int|null, created_at: CarbonInterface}>
     */
    public function recent(string $period, array $governorateIds, int $limit): array;

    public function find(int $id): ?IntakeTicketBatch;

    /**
     * @param  list<int>  $userIds
     * @return array<int, string> name by user id
     */
    public function creatorNames(array $userIds): array;
}
