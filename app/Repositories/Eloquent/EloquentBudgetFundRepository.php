<?php

namespace App\Repositories\Eloquent;

use App\Models\BudgetFund;
use App\Repositories\Contracts\BudgetFundRepository;
use Illuminate\Support\Collection;

class EloquentBudgetFundRepository implements BudgetFundRepository
{
    // A handful of rows: idx_budget_funds_active_order serves the active list.
    public function all(): Collection
    {
        return BudgetFund::query()->orderBy('sort_order')->orderBy('id')->get();
    }

    public function active(): Collection
    {
        return BudgetFund::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
    }

    public function find(int $id): ?BudgetFund
    {
        return BudgetFund::query()->find($id);
    }

    public function findActive(int $id): ?BudgetFund
    {
        return BudgetFund::query()->where('is_active', true)->find($id);
    }

    public function create(array $attributes): BudgetFund
    {
        return BudgetFund::query()->create($attributes);
    }

    public function setActive(BudgetFund $fund, bool $active): BudgetFund
    {
        $fund->forceFill(['is_active' => $active])->save();

        return $fund;
    }

    public function nextSortOrder(): int
    {
        return (int) BudgetFund::query()->max('sort_order') + 1;
    }
}
