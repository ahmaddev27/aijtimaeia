<?php

namespace App\Repositories\Contracts;

use App\Models\CaseStudy;
use App\Services\CaseStudies\PendingQueueFilters;
use Illuminate\Support\Collection;

/** The pending queue: live studies with status pending, oldest first (created_at, then id). */
interface PendingCaseStudyRepository
{
    public function count(PendingQueueFilters $filters): int;

    /**
     * The ids of one page in queue order. Only ids are read for the skipped rows, so a far page does not drag the
     * wide columns along (deferred join).
     *
     * @return list<int>
     */
    public function pageIds(PendingQueueFilters $filters, int $offset, int $limit): array;

    /**
     * The list columns of these studies, with their creator, in the order of $ids.
     *
     * @param  list<int>  $ids
     * @return Collection<int, CaseStudy>
     */
    public function findInOrder(array $ids): Collection;

    /**
     * The next batch after a position of the queue (keyset on created_at, id, never OFFSET).
     *
     * @param  array{0: string, 1: int}|null  $after  [created_at as stored, id] of the last row already read
     * @return Collection<int, CaseStudy>
     */
    public function batchAfter(PendingQueueFilters $filters, ?array $after, int $limit): Collection;

    /** @return list<array{id: int, name: string}> */
    public function creatorOptions(): array;
}
