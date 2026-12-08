<?php

namespace App\Http\Requests\Budgets;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;

class ShowGovernorateBudgetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::BudgetsView->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['page' => ['nullable', 'integer', 'min:1', 'max:100000']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) trans('budgets.attributes');
    }
}
