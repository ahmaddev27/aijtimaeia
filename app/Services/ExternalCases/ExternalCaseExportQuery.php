<?php

namespace App\Services\ExternalCases;

use App\Models\User;

/**
 * What one export of the humanitarian-cases list is asked for: the list's own filters and the user who asks, because
 * the governorate scope is the user's. Held in memory for the length of one request, never stored or queued.
 */
final readonly class ExternalCaseExportQuery
{
    public function __construct(public ExternalCaseListFilters $filters, public User $user) {}
}
