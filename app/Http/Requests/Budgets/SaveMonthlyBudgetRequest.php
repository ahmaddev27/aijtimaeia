<?php

namespace App\Http\Requests\Budgets;

use App\Enums\Currency;
use App\Enums\Permission;
use App\Services\Budgets\BudgetPeriod;
use App\Support\MinorUnits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The monthly amount of every line of one month and one currency, filled in one grid, with the reason for a change. */
class SaveMonthlyBudgetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::BudgetsManage->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'year' => ['required', 'integer', 'between:2000,2100'],
            'month' => ['required', 'integer', 'between:1,12'],
            'currency' => ['required', Rule::enum(Currency::class)],
            'amounts' => ['required', 'array', 'max:200'],
            // A decimal(12,2) column; a monthly amount is never negative, a lower figure is a correction with a reason.
            'amounts.*' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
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

    /** @return array<string, string> line key => amount with two decimals */
    public function amounts(): array
    {
        return array_map(
            fn (mixed $amount): string => MinorUnits::toDecimal(MinorUnits::fromDecimal((string) $amount)),
            (array) $this->validated('amounts'),
        );
    }

    public function note(): ?string
    {
        $note = trim((string) $this->validated('note', ''));

        return $note === '' ? null : $note;
    }
}
