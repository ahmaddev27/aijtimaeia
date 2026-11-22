<?php

namespace App\Repositories\Contracts;

use App\Services\Audit\AuditFilters;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\LazyCollection;
use Spatie\Activitylog\Models\Activity;

/** Read-only access to the audit trail: nothing here updates or deletes an entry. */
interface AuditLogRepository
{
    /**
     * @return Paginator<int, Activity>
     */
    public function paginate(AuditFilters $filters, int $perPage): Paginator;

    public function count(AuditFilters $filters): int;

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
}
