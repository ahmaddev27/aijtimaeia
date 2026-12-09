<?php

namespace App\Http\Requests\Budgets;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;

/** Switches a fund on or off. */
class UpdateBudgetFundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::BudgetsManage->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['is_active' => ['required', 'boolean']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) trans('budgets.attributes');
    }

    public function active(): bool
    {
        return $this->boolean('is_active');
    }
}
