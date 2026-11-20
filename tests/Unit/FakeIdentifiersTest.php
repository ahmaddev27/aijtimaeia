<?php

use Database\Factories\FakeIdentifiers;

function idPassesCheckDigit(string $digits): bool
{
    $sum = 0;
    foreach (str_split($digits) as $position => $digit) {
        $product = (int) $digit * ($position % 2 === 0 ? 1 : 2);
        $sum += $product > 9 ? $product - 9 : $product;
    }

    return $sum % 10 === 0;
}

it('builds nine digit ids with a valid check digit', function () {
    for ($i = 0; $i < 200; $i++) {
        $id = FakeIdentifiers::nationalId();
        expect($id)->toMatch('/^\d{9}$/')->and(idPassesCheckDigit($id))->toBeTrue();
    }
});

it('builds ids that fail the check digit on request', function () {
    for ($i = 0; $i < 50; $i++) {
        expect(idPassesCheckDigit(FakeIdentifiers::invalidChecksumNationalId()))->toBeFalse();
    }
});

it('builds local mobile numbers', function () {
    expect(FakeIdentifiers::phone())->toMatch('/^05\d{8}$/');
});
