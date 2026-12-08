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

    // idx_case_studies_disbursed_at for a period, idx_case_studies_gov_status_date for one governorate, and
    // idx_case_studies_status_created for the cumulative figure. A reverted study has no disbursed status any more.
    public function studySpentGroups(BudgetFilters $filters): array
    {
        $query = CaseStudy::query()->where('status', CaseStudyStatus::Disbursed->value)->toBase();

        return $this->groups($this->inDisbursedPeriod($query, $filters), $filters);
    }

    // idx_external_cases_disbursed_at, idx_external_cases_gov_status_created and idx_external_cases_status_letter_date.
    public function externalSpentGroups(BudgetFilters $filters): array
    {
        $query = ExternalCase::query()->where('status', ExternalCaseStatus::Disbursed->value)->toBase();

        return $this->groups($this->inDisbursedPeriod($query, $filters), $filters);
    }

    // idx_budget_entries_gov_date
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
        // A letter with no governorate or no currency belongs to no budget.
        $query->whereNotNull('governorate_id')->whereNotNull('currency');
        $filters->governorateId === null || $query->where('governorate_id', $filters->governorateId);
        $filters->currency === null || $query->where('currency', $filters->currency->value);

        return $query
            ->groupBy('governorate_id', 'currency')
            ->selectRaw('governorate_id, currency, SUM(amount) as total')
            ->get()
            ->map(fn (object $row): array => [
                'governorate_id' => (int) $row->governorate_id,
                'currency' => (string) $row->currency,
                'total' => (string) $row->total,
            ])
            ->all();
    }
}
