<?php

use App\Enums\Currency;
use App\Services\Budgets\BudgetCalculator;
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

it('puts the three sums of one governorate and currency on one line', function () {
    $lines = (new BudgetCalculator)->lines(
        [['governorate_id' => 1, 'currency' => 'USD', 'total' => '1000.00']],
        [['governorate_id' => 1, 'currency' => 'USD', 'total' => '250.10']],
        [['governorate_id' => 1, 'currency' => 'USD', 'total' => '0.20']],
    );

    expect($lines)->toHaveCount(1)
        ->and($lines[0]->decimals())->toBe([
            'allocated' => '1000.00', 'studies' => '250.10', 'external' => '0.20', 'spent' => '250.30', 'remaining' => '749.70',
        ]);
});

it('keeps two currencies on separate lines and totals them separately', function () {
    $calculator = new BudgetCalculator;
    $lines = $calculator->lines(
        [
            ['governorate_id' => 1, 'currency' => 'ILS', 'total' => '300.00'],
            ['governorate_id' => 1, 'currency' => 'USD', 'total' => '100.00'],
            ['governorate_id' => 2, 'currency' => 'USD', 'total' => '50.00'],
        ],
        [['governorate_id' => 2, 'currency' => 'ILS', 'total' => '20.00']],
        [],
    );
    $totals = $calculator->totals($lines);

    expect(array_map(fn ($line): string => $line->governorateId.$line->currency->value, $lines))->toBe(['1USD', '1ILS', '2USD', '2ILS'])
        ->and(array_map(fn ($line): array => [$line->currency, $line->decimals()['allocated'], $line->decimals()['remaining']], $totals))
        ->toBe([[Currency::Usd, '150.00', '150.00'], [Currency::Ils, '300.00', '280.00']]);
});

it('shows a negative remaining for spending with no allocation', function () {
    $lines = (new BudgetCalculator)->lines([], [['governorate_id' => 3, 'currency' => 'ILS', 'total' => '75.50']], []);

    expect($lines[0]->decimals()['allocated'])->toBe('0.00')
        ->and($lines[0]->decimals()['remaining'])->toBe('-75.50');
});

it('totals only the currencies that have a line', function () {
    $totals = (new BudgetCalculator)->totals((new BudgetCalculator)->lines([['governorate_id' => 1, 'currency' => 'ILS', 'total' => '1.00']], [], []));

    expect($totals)->toHaveCount(1)->and($totals[0]->currency)->toBe(Currency::Ils)->and($totals[0]->governorateId)->toBeNull();
});
