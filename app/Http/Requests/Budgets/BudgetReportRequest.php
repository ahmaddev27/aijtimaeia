<?php

namespace App\Http\Requests\Budgets;

use App\Enums\Permission;
use App\Services\Budgets\BudgetFilters;
use Illuminate\Foundation\Http\FormRequest;

/** The optional period of the budget report. */
class BudgetReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::BudgetsView->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return BudgetFilters::rules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) trans('budgets.attributes');
    }

    public function filters(): BudgetFilters
    {
        return BudgetFilters::fromInput($this->validated());
    }
}
