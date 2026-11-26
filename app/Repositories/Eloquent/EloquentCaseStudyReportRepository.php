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
        // Only a disbursed study has an amount: a currency filter means disbursed studies in that currency.
        $filters->currency === null || $query->where('status', CaseStudyStatus::Disbursed)->where('currency', $filters->currency);

        $rows = $query
            ->groupBy($columns)
            ->selectRaw(implode(', ', $columns).', COUNT(*) as study_count, SUM(amount) as study_total')
            ->toBase()
            ->get();

        return $this->withoutPendingMoney($rows->map(fn (object $row): array => $this->toGroup($row, in_array('status', $columns, true)))->all());
    }

    /**
     * An older pending study can still hold the amount it was created with. It is not money disbursed, so its
     * group loses the currency and the total, and the groups that become equal are merged.
     *
     * @param  list<array<string, mixed>>  $groups
     * @return list<array<string, mixed>>
     */
    private function withoutPendingMoney(array $groups): array
    {
        $merged = [];

        foreach ($groups as $group) {
            $hasMoney = ($group['status'] ?? CaseStudyStatus::Disbursed->value) === CaseStudyStatus::Disbursed->value;
            $hasMoney || $group = ['currency' => null, 'total' => null] + $group;
            $key = ($group['governorate_id'] ?? 0).'|'.($group['status'] ?? '').'|'.($group['currency'] ?? '');
            isset($merged[$key]) ? $merged[$key]['count'] += $group['count'] : $merged[$key] = $group;
        }

        return array_values($merged);
    }

    /** @return array<string, mixed> */
    private function toGroup(object $row, bool $withStatus): array
    {
        $group = [
            'governorate_id' => $row->governorate_id === null ? null : (int) $row->governorate_id,
            'currency' => $row->currency,
            'count' => (int) $row->study_count,
            'total' => $row->study_total === null ? null : (string) $row->study_total,
        ];

        return $withStatus ? ['status' => $row->status] + $group : $group;
    }
}
