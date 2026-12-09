<?php

use App\Services\Budgets\BudgetMonth;

it('names the month and gives its first day', function () {
    $month = new BudgetMonth(2026, 3);

    expect($month->startDate())->toBe('2026-03-01')
        ->and($month->name())->toBe('مارس')
        ->and($month->toArray())->toBe(['year' => 2026, 'month' => 3]);
});

it('reads the month of a date', function () {
    expect(BudgetMonth::ofDate('2026-02-28')->startDate())->toBe('2026-02-01');
});

it('starts and ends in the business zone, as UTC (winter: two hours ahead)', function () {
    $january = new BudgetMonth(2026, 1);

    expect($january->startUtc()->format('Y-m-d H:i:s'))->toBe('2025-12-31 22:00:00')
        ->and($january->endUtc()->format('Y-m-d H:i:s'))->toBe('2026-01-31 22:00:00');
});

it('ends December at the start of January of the next year', function () {
    expect((new BudgetMonth(2026, 12))->endUtc()->format('Y-m-d H:i:s'))->toBe('2026-12-31 22:00:00');
});

it('is the current month in the business zone, so 22:30 UTC on the last day is already the next month', function () {
    $this->travelTo('2026-12-31 22:30:00');

    expect(BudgetMonth::current()->toArray())->toBe(['year' => 2027, 'month' => 1]);
});

it('refuses a month or a year out of range', function (int $year, int $month) {
    new BudgetMonth($year, $month);
})->with([[2026, 0], [2026, 13], [1999, 5], [2101, 5]])->throws(InvalidArgumentException::class);
