<?php

namespace App\Repositories\Eloquent;

use App\Enums\CaseStudyStatus;
use App\Enums\ExternalCaseStatus;
use App\Models\CaseStudy;
use App\Models\ExternalCase;
use App\Models\GovernorateBudgetEntry;
use App\Repositories\Contracts\GovernorateBudgetRepository;
use App\Services\Budgets\BudgetFilters;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;

class EloquentGovernorateBudgetRepository implements GovernorateBudgetRepository
{
    public function addEntry(array $attributes): GovernorateBudgetEntry
    {
        return GovernorateBudgetEntry::query()->create($attributes);
    }

    // idx_budget_entries_report covers the whole query.
    public function allocatedGroups(BudgetFilters $filters): array
    {
        $query = GovernorateBudgetEntry::query()->toBase();
        $filters->from === null || $query->where('entry_date', '>=', $filters->from);
        $filters->to === null || $query->where('entry_date', '<=', $filters->to);

        return $this->groups($query, $filters);
    }

    // A period is served by idx_case_studies_disbursed_at and one governorate by idx_case_studies_gov_status_date.
    // The cumulative figure of every governorate is a scan of the disbursed rows, which the optimizer chooses.
    // A reverted study has no disbursed status any more, so it drops out.
    public function studySpentGroups(BudgetFilters $filters): array
    {
        $query = CaseStudy::query()->where('status', CaseStudyStatus::Disbursed->value)->toBase();

        return $this->groups($this->inDisbursedPeriod($query, $filters), $filters);
    }

    // A period: idx_external_cases_disbursed_at; one governorate: idx_external_cases_gov_status_created; the cumulative
    // figure of every governorate is a scan of the disbursed rows, which the optimizer chooses.
    public function externalSpentGroups(BudgetFilters $filters): array
    {
        $query = ExternalCase::query()->where('status', ExternalCaseStatus::Disbursed->value)->toBase();

        return $this->groups($this->inDisbursedPeriod($query, $filters), $filters);
    }

    // idx_budget_entries_gov_date serves the governorate filter and the date order; the optimizer may pick another.
    public function entriesPage(int $governorateId, int $perPage): LengthAwarePaginator
    {
        return GovernorateBudgetEntry::query()
            ->select(['id', 'governorate_id', 'currency', 'amount', 'entry_date', 'note', 'created_by', 'created_at'])
            ->with('creator:id,name')
            ->where('governorate_id', $governorateId)
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    private function inDisbursedPeriod(Builder $query, BudgetFilters $filters): Builder
    {
        $start = $filters->startUtc();
        $end = $filters->endUtc();
        $start === null || $query->where('disbursed_at', '>=', $start);
        $end === null || $query->where('disbursed_at', '<', $end);

        return $query;
    }

    /** @return list<array{governorate_id: int, currency: string, total: string}> */
    private function groups(Builder $query, BudgetFilters $filters): array
    {
        // A disbursed letter with no governorate still counts (id 0 = unassigned) so no spending vanishes; one with no
        // currency cannot be added to any figure.
        $query->whereNotNull('currency');
        $filters->governorateId === null || $query->where('governorate_id', $filters->governorateId);
        $filters->currency === null || $query->where('currency', $filters->currency->value);

        return $query
            ->groupBy('governorate_id', 'currency')
            ->selectRaw('governorate_id, currency, SUM(amount) as total')
            ->get()
            ->map(fn (object $row): array => [
                'governorate_id' => (int) $row->governorate_id, // NULL becomes 0, the unassigned line
                'currency' => (string) $row->currency,
                'total' => (string) $row->total,
            ])
            ->all();
    }
}
