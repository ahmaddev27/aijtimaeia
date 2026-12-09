<?php

namespace App\Repositories\Eloquent;

use App\Models\CaseStudy;
use App\Models\GovernorateLetter;
use App\Models\MemberRequest;
use App\Repositories\Contracts\GovernorateHomeRepository;
use App\Services\Budgets\BudgetMonth;
use Illuminate\Database\Eloquent\Builder;

class EloquentGovernorateHomeRepository implements GovernorateHomeRepository
{
    // A range on created_at after the governorate: idx_member_requests_gov_created.
    public function requestGroups(int $governorateId, BudgetMonth $month): array
    {
        return $this->inMonth(MemberRequest::query(), $governorateId, $month, 'governorate_id')
            ->toBase()
            ->groupBy('source', 'status')
            ->selectRaw('source, status, COUNT(*) AS total')
            ->get()
            ->map(fn (object $row): array => ['source' => (string) $row->source, 'status' => (string) $row->status, 'total' => (int) $row->total])
            ->all();
    }

    // A range on created_at after the governorate: idx_governorate_letters_gov_created.
    public function letterTotals(int $governorateId, BudgetMonth $month): array
    {
        $row = $this->inMonth(GovernorateLetter::query(), $governorateId, $month, 'governorate_id')
            ->toBase()
            ->selectRaw('COUNT(*) AS letters, COALESCE(SUM(requests_count), 0) AS requests')
            ->first();

        return ['letters' => (int) ($row->letters ?? 0), 'requests' => (int) ($row->requests ?? 0)];
    }

    // The sender governorate, then a range on created_at: idx_case_studies_sender_governorate_created. Soft-deleted studies are out.
    public function studyGroups(int $governorateId, BudgetMonth $month): array
    {
        return $this->inMonth(CaseStudy::query(), $governorateId, $month, 'sender_governorate_id')
            ->toBase()
            ->groupBy('status', 'currency')
            ->selectRaw('status, currency, COUNT(*) AS total, COALESCE(SUM(amount), 0) AS amount')
            ->get()
            ->map(fn (object $row): array => [
                'status' => (string) $row->status,
                'currency' => $row->currency === null ? null : (string) $row->currency,
                'total' => (int) $row->total,
                'amount' => (string) $row->amount,
            ])
            ->all();
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function inMonth(Builder $query, int $governorateId, BudgetMonth $month, string $governorateColumn): Builder
    {
        return $query
            ->where($governorateColumn, $governorateId)
            ->where('created_at', '>=', $month->startUtc()->format('Y-m-d H:i:s'))
            ->where('created_at', '<', $month->endUtc()->format('Y-m-d H:i:s'));
    }
}
