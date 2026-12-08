<?php

use App\Services\Budgets\BudgetLineRef;

it('keys a governorate and a fund apart', function () {
    $governorate = BudgetLineRef::governorate(3);
    $fund = BudgetLineRef::fund(3);

    expect($governorate->key())->toBe('g3')
        ->and($fund->key())->toBe('f3')
        ->and($governorate->isFund())->toBeFalse()
        ->and($fund->isFund())->toBeTrue()
        ->and($governorate->fundId)->toBeNull()
        ->and($fund->governorateId)->toBeNull();
});

it('charges a record to its fund first, else to its governorate, else to nothing', function (?int $governorateId, ?int $fundId, ?string $key) {
    expect(BudgetLineRef::charged($governorateId, $fundId)?->key())->toBe($key);
})->with([
    'governorate only' => [4, null, 'g4'],
    'fund wins over the governorate' => [4, 2, 'f2'],
    'fund only' => [null, 2, 'f2'],
    'neither' => [null, null, null],
]);
