<?php

namespace App\Http\Requests\Budgets;

use App\Enums\Permission;
use App\Services\Budgets\BudgetPeriod;
use Illuminate\Foundation\Http\FormRequest;

/** The month and the currency of the monthly budget report; missing values mean this month in shekels. */
class BudgetReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::BudgetsView->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return BudgetPeriod::rules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) trans('budgets.attributes');
    }

    public function period(): BudgetPeriod
    {
        return BudgetPeriod::fromInput($this->validated());
    }
}
