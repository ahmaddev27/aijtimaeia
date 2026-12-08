<?php

namespace App\Repositories\Contracts;

use App\Models\BudgetFund;
use Illuminate\Support\Collection;

interface BudgetFundRepository
{
    /** @return Collection<int, BudgetFund> every fund in its order, inactive ones too */
    public function all(): Collection;

    /** @return Collection<int, BudgetFund> */
    public function active(): Collection;

    public function find(int $id): ?BudgetFund;

    /** An active fund by id, for the disbursement select. */
    public function findActive(int $id): ?BudgetFund;

    /** @param  array<string, mixed>  $attributes */
    public function create(array $attributes): BudgetFund;

    public function setActive(BudgetFund $fund, bool $active): BudgetFund;

    public function nextSortOrder(): int;
}
