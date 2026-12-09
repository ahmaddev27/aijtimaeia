<?php

namespace App\Http\Requests\Governorate;

use App\Services\Budgets\BudgetMonth;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The month of the portal's home page; missing values mean this month. There is no governorate input on purpose: the
 * numbers are always those of the signed-in account's own governorate.
 */
class ShowGovernorateHomeRequest extends FormRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'month' => ['nullable', 'integer', 'between:1,12'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('governorate_portal.attributes');
    }

    public function month(): BudgetMonth
    {
        $current = BudgetMonth::current();

        return new BudgetMonth((int) ($this->validated('year') ?? $current->year), (int) ($this->validated('month') ?? $current->month));
    }
}
