<?php

namespace App\Http\Requests\Budgets;

use App\Enums\Currency;
use App\Enums\Permission;
use App\Services\Budgets\BudgetLineRef;
use App\Support\BusinessTime;
use App\Support\MinorUnits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** An extra balance (positive amount) or a correction of one (negative amount, with its reason) on a governorate or a fund. */
class StoreBudgetEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::BudgetsManage->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'currency' => ['required', Rule::enum(Currency::class)],
            // A decimal(12,2) column: ten digits before the point, two after it.
            'amount' => ['required', 'regex:/^-?\d{1,10}(\.\d{1,2})?$/'],
            'entry_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.BusinessTime::today()->toDateString()],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) trans('budgets.attributes');
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('amount')) {
                return;
            }

            $minor = MinorUnits::fromDecimal((string) $this->input('amount'));
            $minor === 0 && $validator->errors()->add('amount', __('budgets.errors.amount_zero'));
            $minor < 0 && trim((string) $this->input('note')) === '' && $validator->errors()->add('note', __('budgets.errors.note_required'));
        }];
    }

    /** The line the route names: `{governorate}` or `{fund}`. */
    public function line(): BudgetLineRef
    {
        return $this->route('fund') !== null
            ? BudgetLineRef::fund((int) $this->route('fund'))
            : BudgetLineRef::governorate((int) $this->route('governorate'));
    }

    public function currency(): Currency
    {
        return Currency::from((string) $this->validated('currency'));
    }

    public function amount(): string
    {
        return MinorUnits::toDecimal(MinorUnits::fromDecimal((string) $this->validated('amount')));
    }

    public function entryDate(): string
    {
        return (string) $this->validated('entry_date');
    }

    public function note(): ?string
    {
        $note = trim((string) $this->validated('note', ''));

        return $note === '' ? null : $note;
    }
}
