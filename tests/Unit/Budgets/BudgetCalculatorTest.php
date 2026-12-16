<?php

use App\Services\Budgets\BudgetCalculator;
use App\Services\Budgets\BudgetLineRef;
use App\Support\MinorUnits;

it('reads and writes decimal strings without a float', function (string $decimal, int $minor) {
    expect(MinorUnits::fromDecimal($decimal))->toBe($minor)
        ->and(MinorUnits::toDecimal($minor))->toBe(number_format($minor / 100, 2, '.', ''));
})->with([
    ['0.00', 0],
    ['0.10', 10],
    ['1234.50', 123450],
    ['-5.05', -505],
    ['9999999999.99', 999999999999],
    ['-0.01', -1],
]);

/** @return array{governorate_id: int|null, budget_fund_id: int|null, carried: string, monthly: string, extra: string} */
function entryGroup(?int $governorateId, ?int $fundId, string $carried = '0.00', string $monthly = '0.00', string $extra = '0.00'): array
{
    return ['governorate_id' => $governorateId, 'budget_fund_id' => $fundId, 'carried' => $carried, 'monthly' => $monthly, 'extra' => $extra];
}

/** @return array{governorate_id: int|null, budget_fund_id: int|null, budget_governorate_id: int|null, before: string, month: string} */
function spendGroup(?int $governorateId, ?int $fundId, string $before = '0.00', string $month = '0.00', ?int $chosenGovernorateId = null): array
{
    return ['governorate_id' => $governorateId, 'budget_fund_id' => $fundId, 'budget_governorate_id' => $chosenGovernorateId, 'before' => $before, 'month' => $month];
}

it('charges a spend group to its chosen governorate instead of its own, and a fund before both', function () {
    $figures = (new BudgetCalculator)->figures([], [spendGroup(1, null, '0.00', '40.00', 2), spendGroup(1, 9, '0.00', '5.00', 2)], []);

    expect($figures)->toHaveKeys(['g2', 'f9'])->not->toHaveKey('g1')
        ->and($figures['g2']['spent'])->toBe(4000)
        ->and($figures['f9']['spent'])->toBe(500);
});

it('has no carry-over in the first month: monthly minus spent is what is left', function () {
    $figures = (new BudgetCalculator)->figures(
        [entryGroup(1, null, '0.00', '1000.00')],
        [spendGroup(1, null, '0.00', '250.10')],
        [spendGroup(1, null, '0.00', '0.20')],
    );

    expect($figures)->toHaveCount(1)
        ->and($figures['g1'])->toMatchArray(['spent' => 25030, 'monthly' => 100000, 'carried' => 0, 'extra' => 0]);
});

it('carries a positive balance: entries before the month minus spending before it', function () {
    // 500.00 allocated before, 120.00 spent before: 380.00 carried. Month: 1000.00 monthly, 300.00 spent.
    $figures = (new BudgetCalculator)->figures(
        [entryGroup(1, null, '500.00', '1000.00')],
        [spendGroup(1, null, '120.00', '300.00')],
        [],
    );

    expect($figures['g1'])->toMatchArray(['carried' => 38000, 'monthly' => 100000, 'spent' => 30000]);
});

it('carries a negative balance when more was spent than was available', function () {
    // 100.00 allocated before, 250.00 spent before: -150.00 carried, so the month starts 150.00 short.
    $figures = (new BudgetCalculator)->figures(
        [entryGroup(1, null, '100.00', '1000.00')],
        [spendGroup(1, null, '200.00', '0.00')],
        [spendGroup(1, null, '50.00', '0.00')],
    );

    expect($figures['g1']['carried'])->toBe(-15000);
});

it('sums studies and humanitarian cases of one line together', function () {
    $figures = (new BudgetCalculator)->figures(
        [],
        [spendGroup(2, null, '10.00', '20.00')],
        [spendGroup(2, null, '1.50', '2.25')],
    );

    expect($figures['g2'])->toMatchArray(['spent' => 2225, 'carried' => -1150, 'monthly' => 0, 'extra' => 0]);
});

it('charges spending to the fund and never to the governorate when a fund is set', function () {
    $figures = (new BudgetCalculator)->figures(
        [entryGroup(1, null, '0.00', '100.00'), entryGroup(null, 2, '0.00', '300.00')],
        [spendGroup(1, 2, '0.00', '40.00')],
        [],
    );

    expect(array_keys($figures))->toBe(['g1', 'f2'])
        ->and($figures['g1']['spent'])->toBe(0)
        ->and($figures['f2']['spent'])->toBe(4000);
});

it('keeps the extra balance apart from the monthly amount', function () {
    $figures = (new BudgetCalculator)->figures([entryGroup(1, null, '0.00', '1000.00', '200.00')], [spendGroup(1, null, '0.00', '300.00')], []);

    expect($figures['g1'])->toMatchArray(['monthly' => 100000, 'extra' => 20000, 'spent' => 30000]);
});

it('ignores spending that belongs to neither a governorate nor a fund', function () {
    expect((new BudgetCalculator)->figures([], [spendGroup(null, null, '5.00', '5.00')], []))->toBe([]);
});

it('picks the line of a record: its fund, else its chosen governorate, else its own governorate', function () {
    expect(BudgetLineRef::charged(1, 9, 2)->key())->toBe('f9')
        ->and(BudgetLineRef::charged(1, null, 2)->key())->toBe('g2')
        ->and(BudgetLineRef::charged(1, null, null)->key())->toBe('g1')
        ->and(BudgetLineRef::charged(null, null, 2)->key())->toBe('g2')
        ->and(BudgetLineRef::charged(null, null, null))->toBeNull();
});
