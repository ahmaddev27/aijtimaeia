<?php

namespace App\Http\Requests\Budgets;

use App\Enums\Permission;

/** The «موازنة شهر» screen: the month and the currency whose monthly amounts are filled in. */
class MonthlyBudgetRequest extends BudgetReportRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::BudgetsManage->value) ?? false;
    }
}
