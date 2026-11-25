<?php

namespace App\Repositories\Eloquent;

use App\Enums\CaseStudyStatus;
use App\Models\CaseStudy;
use App\Repositories\Contracts\CaseStudyReportRepository;
use App\Services\Reports\CaseStudyReportFilters;
use Illuminate\Database\Eloquent\Builder;

class EloquentCaseStudyReportRepository implements CaseStudyReportRepository
{
    // idx_case_studies_letter_date for a period alone; idx_case_studies_gov_status_date when the governorate and
    // the status are set too.
    public function studyGroups(CaseStudyReportFilters $filters): array
    {
        $query = CaseStudy::query()
            ->where('letter_date', '>=', $filters->from)
            ->where('letter_date', '<=', $filters->to);

        $filters->status === null || $query->where('status', $filters->status);

        return $this->groups($query, $filters, ['governorate_id', 'status', 'currency']);
    }

    // idx_case_studies_disbursed_at
    public function disbursementGroups(CaseStudyReportFilters $filters): array
    {
        $query = CaseStudy::query()
            ->where('disbursed_at', '>=', $filters->startUtc())
            ->where('disbursed_at', '<', $filters->endUtc())
            ->where('status', CaseStudyStatus::Disbursed);

        return $this->groups($query, $filters, ['governorate_id', 'currency']);
    }

    /**
     * @param  Builder<CaseStudy>  $query
     * @param  list<string>  $columns
     * @return list<array<string, mixed>>
     */
    private function groups(Builder $query, CaseStudyReportFilters $filters, array $columns): array
    {
        $filters->governorateId === null || $query->where('governorate_id', $filters->governorateId);
        $filters->currency === null || $query->where('currency', $filters->currency);

        return $query
            ->groupBy($columns)
            ->selectRaw(implode(', ', $columns).', COUNT(*) as study_count, SUM(amount) as study_total')
            ->toBase()
            ->get()
            ->map(fn (object $row): array => $this->toGroup($row, in_array('status', $columns, true)))
            ->all();
    }

    /** @return array<string, mixed> */
    private function toGroup(object $row, bool $withStatus): array
    {
        $group = [
            'governorate_id' => $row->governorate_id === null ? null : (int) $row->governorate_id,
            'currency' => $row->currency,
            'count' => (int) $row->study_count,
            'total' => (string) $row->study_total,
        ];

        return $withStatus ? ['status' => $row->status] + $group : $group;
    }
}
