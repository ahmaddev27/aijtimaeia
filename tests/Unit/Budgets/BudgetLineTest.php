<?php

use App\Services\Budgets\BudgetLine;
use App\Services\Budgets\BudgetLineRef;

it('computes available and remaining from the four parts', function () {
    // available = 1000.00 + 380.00; remaining = 1380.00 + 200.00 - 300.00
    $line = new BudgetLine(BudgetLineRef::governorate(1), 'محافظة تجريبية', 30000, 100000, 38000, 20000);

    expect($line->available())->toBe(138000)
        ->and($line->remaining())->toBe(128000)
        ->and($line->decimals())->toBe([
            'spent' => '300.00', 'monthly' => '1000.00', 'carried' => '380.00', 'available' => '1380.00', 'extra' => '200.00', 'remaining' => '1280.00',
        ]);
});

it('goes negative when more was spent than there is, and with a negative carry-over', function () {
    $line = new BudgetLine(BudgetLineRef::fund(1), 'صندوق', 5000, 1000, -2500);

    expect($line->available())->toBe(-1500)
        ->and($line->remaining())->toBe(-6500)
        ->and($line->decimals()['remaining'])->toBe('-65.00');
});

it('is empty only when every part is zero', function () {
    expect((new BudgetLine(null, 'x'))->isEmpty())->toBeTrue()
        ->and((new BudgetLine(null, 'x', 0, 0, -1))->isEmpty())->toBeFalse()
        ->and((new BudgetLine(null, 'x', 0, 0, 0, 1))->isEmpty())->toBeFalse();
});

it('totals every part of the lines it is given', function () {
    $total = BudgetLine::total('المجموع', [
        new BudgetLine(BudgetLineRef::governorate(1), 'أ', 100, 1000, 50, 10),
        new BudgetLine(BudgetLineRef::fund(2), 'ب', 200, 2000, -70, 20),
    ]);

    expect($total->ref)->toBeNull()
        ->and($total->name)->toBe('المجموع')
        ->and([$total->spent, $total->monthly, $total->carried, $total->extra])->toBe([300, 3000, -20, 30])
        ->and($total->remaining())->toBe(3000 - 20 + 30 - 300);
});
