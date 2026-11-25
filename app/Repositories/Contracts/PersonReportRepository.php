<?php

namespace App\Repositories\Contracts;

use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;

/**
 * The aggregate queries behind the persons reports. Every count excludes soft-deleted people and returns
 * ids and numbers only: names come from the cached lookup maps, never from a join.
 */
interface PersonReportRepository
{
    /**
     * People per governorate, sector and region. A null id is a person with no value there.
     *
     * @return list<array<string, mixed>> rows of governorate_id, sector_id, region_id (int|null) and total (int)
     */
    public function structureCounts(?int $governorateId, ?int $sectorId): array;

    /** @return list<array<string, mixed>> rows of org_task_id (int|null) and total (int) */
    public function taskCounts(?int $governorateId): array;

    public function leadershipCount(?int $governorateId): int;

    public function allowanceCount(?int $governorateId): int;

    /**
     * People holding a role in each committee (one per person, however many roles).
     *
     * @return array<int, int> committee id => people
     */
    public function committeeCounts(?int $governorateId, ?int $committeeId): array;

    /** @return array<string, int> id status value => people */
    public function idStatusCounts(?int $governorateId): array;

    /**
     * People with no value for a hierarchy level or task: governorate, sector, region, org_task.
     *
     * @return array<string, int>
     */
    public function unlinkedCounts(?int $governorateId): array;

    /**
     * Review items per type and status. With a governorate, only items about people of that governorate.
     *
     * @return list<array{type: string, status: string, total: int}>
     */
    public function reviewCounts(?int $governorateId, ?DataReviewType $type, ?DataReviewStatus $status): array;
}
