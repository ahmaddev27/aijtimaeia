<?php

use App\Support\DecimalAmount;

it('sums decimal text through cents', function (array $amounts, string $total) {
    expect(DecimalAmount::sum($amounts))->toBe($total);
})->with([
    'fractions that floats get wrong' => [['0.10', '0.20'], '0.30'],
    'mixed scales' => [['100.5', '200', '0.25'], '300.75'],
    'one amount' => [['19.99'], '19.99'],
    'large' => [['99999999.99', '0.01'], '100000000.00'],
]);

it('refuses text that is not an amount', function (string $text) {
    DecimalAmount::toCents($text);
})->with(['abc', '-5', '1,5', ''])->throws(InvalidArgumentException::class);
