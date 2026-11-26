<?php

use App\Enums\Currency;
use App\Support\Money;

it('prints the number then the Arabic currency word', function () {
    expect(Money::format('400.00', Currency::Ils))->toBe('400 شيكل')
        ->and(Money::format('100', Currency::Usd))->toBe('100 دولار')
        ->and(Money::format('12.50', Currency::Ils))->toBe('12.5 شيكل');
});

it('prints a dash when the amount or the currency is missing', function () {
    expect(Money::format(null, Currency::Ils))->toBe('—')
        ->and(Money::format('400', null))->toBe('—');
});
