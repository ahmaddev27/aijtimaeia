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

it('reads a chosen governorate that is the own one as no chosen line', function (?int $chosen, ?int $own, ?int $expected) {
    expect(BudgetLineRef::chosen($chosen, $own))->toBe($expected);
})->with([
    'another governorate' => [3, 4, 3],
    'the own one' => [3, 3, null],
    'none chosen' => [null, 3, null],
    'no own governorate' => [3, null, 3],
    'neither' => [null, null, null],
]);
