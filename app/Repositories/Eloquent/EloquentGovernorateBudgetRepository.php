<?php

namespace App\Repositories\Eloquent;

use App\Enums\BudgetEntryKind;
use App\Enums\CaseStudyStatus;
use App\Enums\ExternalCaseStatus;
use App\Models\CaseStudy;
use App\Models\ExternalCase;
use App\Models\Governorate;
use App\Models\GovernorateBudgetEntry;
use App\Repositories\Contracts\GovernorateBudgetRepository;
use App\Services\Budgets\BudgetLineRef;
use App\Services\Budgets\BudgetPeriod;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;

class EloquentGovernorateBudgetRepository implements GovernorateBudgetRepository
{
    /** The governorate a record's amount is charged to when it has no fund: the chosen one, else its own (see `BudgetLineRef::charged()`). */
    private const CHARGED_GOVERNORATE = 'COALESCE(budget_governorate_id, governorate_id)';

    public function addEntry(array $attributes): GovernorateBudgetEntry
    {
        return GovernorateBudgetEntry::query()->create($attributes);
    }

    public function addEntries(array $rows): void
    {
        $rows === [] || GovernorateBudgetEntry::query()->insert($rows);
    }

    // idx_budget_entries_month covers the whole query: currency, a range of months, the line, the kind and the amount.
    public function entrySums(BudgetPeriod $period, ?BudgetLineRef $line = null): array
    {
        $month = $period->month->startDate();

        return $this->ofLine(GovernorateBudgetEntry::query()->toBase(), $line)
            ->where('currency', $period->currency->value)
            ->where('budget_month', '<=', $month)
            ->groupBy('governorate_id', 'budget_fund_id')
            ->selectRaw(
                'governorate_id, budget_fund_id,'
                .' SUM(CASE WHEN budget_month < ? THEN amount ELSE 0 END) AS carried,'
                .' SUM(CASE WHEN budget_month = ? AND kind = ? THEN amount ELSE 0 END) AS monthly,'
                .' SUM(CASE WHEN budget_month = ? AND kind = ? THEN amount ELSE 0 END) AS extra',
                [$month, $month, BudgetEntryKind::Monthly->value, $month, BudgetEntryKind::Extra->value],
            )
            ->get()
            ->map(fn (object $row): array => [
                'governorate_id' => $row->governorate_id === null ? null : (int) $row->governorate_id,
                'budget_fund_id' => $row->budget_fund_id === null ? null : (int) $row->budget_fund_id,
                'carried' => (string) $row->carried,
                'monthly' => (string) $row->monthly,
                'extra' => (string) $row->extra,
            ])
            ->all();
    }

    // A range on disbursed_at: idx_case_studies_disbursed_at. A reverted or rejected study has no disbursed status.
    public function studySpend(BudgetPeriod $period, ?BudgetLineRef $line = null): array
    {
        $query = CaseStudy::query()->where('status', CaseStudyStatus::Disbursed->value)->toBase();

        return $this->spend($this->ofLine($query, $line, disbursed: true), $period);
    }

    // A range on disbursed_at: idx_external_cases_disbursed_at.
    public function externalSpend(BudgetPeriod $period, ?BudgetLineRef $line = null): array
    {
        $query = ExternalCase::query()->where('status', ExternalCaseStatus::Disbursed->value)->toBase();

        return $this->spend($this->ofLine($query, $line, disbursed: true), $period);
    }

    public function activeGovernorateIds(): array
    {
        return Governorate::query()->where('is_active', true)->orderBy('id')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    // idx_budget_entries_gov_date / idx_budget_entries_fund_date serve the line filter and the date order.
    public function entriesPage(BudgetLineRef $line, int $perPage): LengthAwarePaginator
    {
        return GovernorateBudgetEntry::query()
            ->select(['id', 'governorate_id', 'budget_fund_id', 'currency', 'kind', 'budget_month', 'amount', 'entry_date', 'note', 'created_by', 'created_at'])
            ->with('creator:id,name')
            ->when($line->isFund(), fn ($query) => $query->where('budget_fund_id', $line->fundId), fn ($query) => $query->where('governorate_id', $line->governorateId))
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * The same rule as `BudgetLineRef::charged()` on the disbursed records: a fund line is its fund; a governorate line
     * is the records with no fund charged to that governorate. The ledger has no chosen governorate, so it keeps its own filter.
     */
    private function ofLine(Builder $query, ?BudgetLineRef $line, bool $disbursed = false): Builder
    {
        return match (true) {
            $line === null => $query,
            $line->isFund() => $query->where('budget_fund_id', $line->fundId),
            ! $disbursed => $query->where('governorate_id', $line->governorateId)->whereNull('budget_fund_id'),
            default => $query->whereNull('budget_fund_id')->whereRaw(self::CHARGED_GOVERNORATE.' = ?', [$line->governorateId]),
        };
    }

    /** @return list<array{governorate_id: int|null, budget_fund_id: int|null, budget_governorate_id: int|null, before: string, month: string}> */
    private function spend(Builder $query, BudgetPeriod $period): array
    {
        $start = $period->month->startUtc();

        return $query
            ->where('currency', $period->currency->value)
            ->where('disbursed_at', '<', $period->month->endUtc())
            ->groupBy('governorate_id', 'budget_fund_id', 'budget_governorate_id')
            ->selectRaw(
                'governorate_id, budget_fund_id, budget_governorate_id,'
                .' SUM(CASE WHEN disbursed_at < ? THEN amount ELSE 0 END) AS before_month,'
                .' SUM(CASE WHEN disbursed_at >= ? THEN amount ELSE 0 END) AS in_month',
                [$start, $start],
            )
            ->get()
            ->map(fn (object $row): array => [
                'governorate_id' => $row->governorate_id === null ? null : (int) $row->governorate_id,
                'budget_fund_id' => $row->budget_fund_id === null ? null : (int) $row->budget_fund_id,
                'budget_governorate_id' => $row->budget_governorate_id === null ? null : (int) $row->budget_governorate_id,
                'before' => (string) $row->before_month,
                'month' => (string) $row->in_month,
            ])
            ->all();
    }
}
