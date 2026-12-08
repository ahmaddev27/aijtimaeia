<?php

use App\Enums\Currency;
use App\Services\Budgets\BudgetPeriod;

it('reads the month and currency from the input', function () {
    $period = BudgetPeriod::fromInput(['year' => '2026', 'month' => '5', 'currency' => 'USD']);

    expect($period->month->toArray())->toBe(['year' => 2026, 'month' => 5])
        ->and($period->currency)->toBe(Currency::Usd)
        ->and($period->toArray())->toBe(['year' => 2026, 'month' => 5, 'currency' => 'USD']);
});

it('falls back to the current month in shekels', function () {
    $this->travelTo('2026-07-10 10:00:00');

    expect(BudgetPeriod::fromInput([])->toArray())->toBe(['year' => 2026, 'month' => 7, 'currency' => 'ILS'])
        ->and(BudgetPeriod::fromInput(['currency' => 'EUR'])->currency)->toBe(Currency::Ils);
});

it('declares nullable rules for the three fields', function () {
    expect(array_keys(BudgetPeriod::rules()))->toBe(['year', 'month', 'currency']);
});
