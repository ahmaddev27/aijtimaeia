<?php

namespace App\Services\Budgets;

use App\Enums\Currency;
use Illuminate\Validation\Rule;

/** What the monthly report is computed over: one month and one currency, never a mix of currencies. */
final readonly class BudgetPeriod
{
    public function __construct(public BudgetMonth $month, public Currency $currency) {}

    /** @param  array<string, mixed>  $input  validated by `rules()`; missing values mean the current month in shekels */
    public static function fromInput(array $input): self
    {
        $current = BudgetMonth::current();
        $month = new BudgetMonth((int) ($input['year'] ?? $current->year), (int) ($input['month'] ?? $current->month));

        return new self($month, Currency::tryFrom((string) ($input['currency'] ?? '')) ?? Currency::Ils);
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'currency' => ['nullable', Rule::enum(Currency::class)],
        ];
    }

    /** @return array{year: int, month: int, currency: string} */
    public function toArray(): array
    {
        return [...$this->month->toArray(), 'currency' => $this->currency->value];
    }
}
