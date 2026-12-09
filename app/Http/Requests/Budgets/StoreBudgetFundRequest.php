<?php

namespace App\Http\Requests\Budgets;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A new fund of the budget. */
class StoreBudgetFundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::BudgetsManage->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:100', Rule::unique('budget_funds', 'name')]];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) trans('budgets.attributes');
    }

    public function name(): string
    {
        return trim((string) $this->validated('name'));
    }

    protected function prepareForValidation(): void
    {
        is_string($this->input('name')) && $this->merge(['name' => trim($this->input('name'))]);
    }
}
