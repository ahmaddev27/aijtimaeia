<?php

namespace App\Repositories\Contracts;

use App\Services\Audit\AuditFilters;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\LazyCollection;
use Spatie\Activitylog\Models\Activity;

/**
 * Access to the audit trail. It is append-only except for the one owner-approved wipe (FR-AUD-05), which
 * deletes in id-bounded chunks and never updates an entry.
 */
interface AuditLogRepository
{
    /**
     * @return Paginator<int, Activity>
     */
    public function paginate(AuditFilters $filters, int $perPage): Paginator;

    /**
     * Newest first, read in id-bounded chunks so memory stays flat.
     *
     * @return LazyCollection<int, Activity>
     */
    public function stream(AuditFilters $filters, int $chunk = 1000): LazyCollection;

    /**
     * Staff accounts that appear as causers, for the user filter: [id, name].
     *
     * @return list<array{id: int, name: string}>
     */
    public function causerOptions(): array;

    public function count(): int;

    /** The highest entry id, 0 when the trail is empty: the wipe stops there, so entries written meanwhile survive. */
    public function lastId(): int;

    /** Deletes at most $limit entries whose id is at most $upToId and returns how many went. */
    public function deleteChunk(int $upToId, int $limit): int;
}
