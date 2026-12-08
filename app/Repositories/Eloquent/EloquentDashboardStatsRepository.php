<?php

namespace App\Repositories\Eloquent;

use App\Enums\CaseStudyStatus;
use App\Enums\DataReviewStatus;
use App\Enums\ExternalCaseStatus;
use App\Models\CaseStudy;
use App\Models\DataReview;
use App\Models\ExternalCase;
use App\Models\Governorate;
use App\Models\Person;
use App\Repositories\Contracts\DashboardStatsRepository;
use App\Support\OutgoingNumberInput;
use Carbon\CarbonImmutable;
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

    // idx_data_reviews_status_type (status = open), then the persons primary key: a deleted person is not in the list the card opens
    public function personsNeedingReviewCount(): int
    {
        return (int) DataReview::query()
            ->where('status', DataReviewStatus::Open)
            ->whereNotNull('person_id')
            ->whereExists(fn ($people) => $people
                ->selectRaw('1')
                ->from('persons')
                ->whereColumn('persons.id', 'data_reviews.person_id')
                ->whereNull('persons.deleted_at'))
            ->toBase()
            ->selectRaw('COUNT(DISTINCT person_id) as total')
            ->value('total');
    }

    // idx_case_studies_status_created
    public function oldestPendingCreatedAt(): ?CarbonInterface
    {
        $oldest = CaseStudy::query()->where('status', CaseStudyStatus::Pending)->min('created_at');

        return $oldest === null ? null : CarbonImmutable::parse($oldest, 'UTC');
    }

    // idx_case_studies_created_at (forced: a wide range can look like most of a small table): one pass, one conditional sum per month, so no query per month
    public function createdCountsByMonth(array $rangesUtc): array
    {
        $sums = $this->monthlySums($rangesUtc, 'created_at', '1');
        $row = CaseStudy::query()
            ->forceIndex('idx_case_studies_created_at')
            ->where('created_at', '>=', $rangesUtc[0]['from'])
            ->toBase()
            ->selectRaw($sums['sql'], $sums['bindings'])
            ->first();

        return array_map(fn (int $i): int => (int) ($row->{'m'.$i} ?? 0), array_keys($rangesUtc));
    }

    // idx_case_studies_disbursed_at, forced for the same reason
    public function disbursedTotalsByMonth(array $rangesUtc): array
    {
        $sums = $this->monthlySums($rangesUtc, 'disbursed_at', 'amount');
        $rows = CaseStudy::query()
            ->forceIndex('idx_case_studies_disbursed_at')
            ->where('status', CaseStudyStatus::Disbursed)
            ->where('disbursed_at', '>=', $rangesUtc[0]['from'])
            ->groupBy('currency')
            ->toBase()
            ->selectRaw('currency, '.$sums['sql'], $sums['bindings'])
            ->get();
        $totals = [];

        foreach ($rows as $row) {
            $totals[(string) $row->currency] = array_map(fn (int $i): string => (string) $row->{'m'.$i}, array_keys($rangesUtc));
        }

        return $totals;
    }

    // idx_case_studies_status_created (covering)
    public function caseStudyStatusCounts(): array
    {
        return CaseStudy::query()
            ->groupBy('status')
            ->toBase()
            ->selectRaw('status, COUNT(*) as total')
            ->pluck('total', 'status')
            ->map(fn ($total): int => (int) $total)
            ->all();
    }

    // idx_persons_gov_name (covering: governorate_id, full_name, deleted_at), forced so the table is not read
    public function personCountsByGovernorate(int $limit): array
    {
        return Person::query()
            ->forceIndex('idx_persons_gov_name')
            ->whereNotNull('governorate_id')
            ->groupBy('governorate_id')
            ->orderByDesc('total')
            ->limit($limit)
            ->toBase()
            ->selectRaw('governorate_id, COUNT(*) as total')
            ->pluck('total', 'governorate_id')
            ->map(fn ($total): int => (int) $total)
            ->all();
    }

    // primary key
    public function governorateNames(array $ids): array
    {
        return Governorate::query()->whereIn('id', $ids)->pluck('name', 'id')->all();
    }

    // idx_data_reviews_status_type (covering)
    public function openReviewCountsByType(): array
    {
        return DataReview::query()
            ->where('status', DataReviewStatus::Open)
            ->groupBy('type')
            ->toBase()
            ->selectRaw('type, COUNT(*) as total')
            ->pluck('total', 'type')
            ->map(fn ($total): int => (int) $total)
            ->all();
    }

    // idx_case_studies_status_created, read backwards
    public function recentPending(int $limit): array
    {
        $studies = CaseStudy::query()
            ->where('status', CaseStudyStatus::Pending)
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get(['id', 'outgoing_number', 'outgoing_year', 'person_snapshot', 'letter_date']);
        $rows = [];

        foreach ($studies as $study) {
            $snapshot = $study->getAttribute('person_snapshot');

            $rows[] = [
                'id' => $study->id,
                'outgoing_number' => OutgoingNumberInput::label($study->outgoing_number, $study->outgoing_year),
                'name' => is_array($snapshot) ? (string) ($snapshot['full_name'] ?? '') : '',
                'letter_date' => substr((string) $study->getRawOriginal('letter_date'), 0, 10),
            ];
        }

        return $rows;
    }

    // idx_external_cases_status_letter_date (covering)
    public function externalCaseStatusCounts(): array
    {
        return ExternalCase::query()
            ->groupBy('status')
            ->toBase()
            ->selectRaw('status, COUNT(*) as total')
            ->pluck('total', 'status')
            ->map(fn ($total): int => (int) $total)
            ->all();
    }

    // idx_external_cases_disbursed_at
    public function externalDisbursedTotalsByCurrency(CarbonInterface $fromUtc, CarbonInterface $toUtc): array
    {
        return ExternalCase::query()
            ->where('status', ExternalCaseStatus::Disbursed)
            ->where('disbursed_at', '>=', $fromUtc)
            ->where('disbursed_at', '<', $toUtc)
            ->groupBy('currency')
            ->selectRaw('currency, SUM(amount) as total')
            ->pluck('total', 'currency')
            ->map(fn ($total): string => (string) $total)
            ->all();
    }

    // idx_external_cases_rejected_at
    public function externalRejectedCount(CarbonInterface $fromUtc, CarbonInterface $toUtc): int
    {
        return ExternalCase::query()
            ->where('status', ExternalCaseStatus::Rejected)
            ->where('rejected_at', '>=', $fromUtc)
            ->where('rejected_at', '<', $toUtc)
            ->count();
    }

    /**
     * One conditional SUM per range: `m0` ... `m11`, so a 12-month chart costs one grouped query.
     *
     * @param  list<array{from: CarbonInterface, to: CarbonInterface}>  $ranges
     * @return array{sql: string, bindings: list<string>}
     */
    private function monthlySums(array $ranges, string $column, string $value): array
    {
        $sql = [];
        $bindings = [];

        foreach ($ranges as $i => $range) {
            $sql[] = "COALESCE(SUM(CASE WHEN {$column} >= ? AND {$column} < ? THEN {$value} ELSE 0 END), 0) AS m{$i}";
            array_push($bindings, $range['from']->format('Y-m-d H:i:s'), $range['to']->format('Y-m-d H:i:s'));
        }

        return ['sql' => implode(', ', $sql), 'bindings' => $bindings];
    }
}
