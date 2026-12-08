<?php

namespace App\Services\Reports;

use App\Models\User;

/**
 * Cuts the cached aggregates down to the sections the user may see, so a number never leaves the server
 * for a user who cannot open the screen it comes from.
 *
 * @phpstan-import-type Snapshot from DashboardStatsService
 */
class DashboardStatsFilters
{
    /** @var array<string, list<string>> permission => the keys of `stats:dashboard` it unlocks */
    private const SECTIONS = [
        'persons.view' => ['persons', 'persons_needing_review', 'persons_by_governorate'],
        'disbursements.view' => ['pending', 'oldest_pending_at', 'by_status'],
        'reports.view' => ['disbursed_month', 'rejected_month', 'disbursed_by_month'],
        'case_studies.view' => ['created_month', 'created_by_month'],
        'data_review.manage' => ['open_reviews_by_type'],
        // The numbers are for every governorate, so only a user who reaches all of them gets the section.
        'external_cases.all_governorates' => ['external'],
    ];

    /**
     * @param  Snapshot  $snapshot
     * @return Snapshot|null null when the user may see no section at all
     */
    public function filter(User $user, array $snapshot): ?array
    {
        $keys = [];

        foreach (self::SECTIONS as $permission => $sectionKeys) {
            $user->can($permission) && $keys = [...$keys, ...$sectionKeys];
        }

        if ($keys === []) {
            return null;
        }

        return ['stats' => array_intersect_key($snapshot['stats'], array_flip($keys)), 'meta' => $snapshot['meta']];
    }

    public function canSeeAny(User $user): bool
    {
        foreach (array_keys(self::SECTIONS) as $permission) {
            if ($user->can($permission)) {
                return true;
            }
        }

        return false;
    }
}
