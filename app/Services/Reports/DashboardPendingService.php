<?php

namespace App\Services\Reports;

use App\Enums\Permission;
use App\Models\User;
use App\Repositories\Contracts\DashboardStatsRepository;

/** The newest pending studies. Read on every page request (5 rows, one indexed query), never cached. */
class DashboardPendingService
{
    private const LIMIT = 5;

    public function __construct(private readonly DashboardStatsRepository $stats) {}

    /** @return list<array{id: int, outgoing_number: string, name: string, letter_date: string, amount: string, currency: string, href: string}>|null */
    public function for(User $user): ?array
    {
        if (! $user->can(Permission::DisbursementsView->value)) {
            return null;
        }

        return array_map(
            fn (array $row): array => $row + ['href' => route('disbursements.show', $row['id'], absolute: false)],
            $this->stats->recentPending(self::LIMIT),
        );
    }
}
