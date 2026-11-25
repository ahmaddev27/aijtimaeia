<?php

namespace App\Repositories\Eloquent;

use App\Enums\CaseStudyStatus;
use App\Models\CaseStudy;
use App\Models\Person;
use App\Repositories\Contracts\DashboardStatsRepository;
use Carbon\CarbonInterface;

class EloquentDashboardStatsRepository implements DashboardStatsRepository
{
    // Soft-deleted people are excluded, and `persons` has no index on deleted_at: this count scans the table. It
    // runs only inside the background job (never per request), and the missing index is reported in the PR.
    public function personCount(): int
    {
        return Person::query()->count();
    }

    // idx_case_studies_status_created
    public function pendingCaseStudyCount(): int
    {
        return CaseStudy::query()->where('status', CaseStudyStatus::Pending)->count();
    }

    // idx_case_studies_disbursed_at
    public function disbursedTotalsByCurrency(CarbonInterface $fromUtc, CarbonInterface $toUtc): array
    {
        return CaseStudy::query()
            ->where('status', CaseStudyStatus::Disbursed)
            ->where('disbursed_at', '>=', $fromUtc)
            ->where('disbursed_at', '<', $toUtc)
            ->groupBy('currency')
            ->selectRaw('currency, SUM(amount) as total')
            ->pluck('total', 'currency')
            ->map(fn ($total): string => (string) $total)
            ->all();
    }

    // idx_case_studies_rejected_at
    public function rejectedCount(CarbonInterface $fromUtc, CarbonInterface $toUtc): int
    {
        return CaseStudy::query()
            ->where('status', CaseStudyStatus::Rejected)
            ->where('rejected_at', '>=', $fromUtc)
            ->where('rejected_at', '<', $toUtc)
            ->count();
    }
}
