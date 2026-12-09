<?php

use App\Enums\IdStatus;
use App\Support\NationalId;
use App\Support\NumericText;
use Tests\Support\FakeNationalId;

it('generates fake ids with the requested checksum', function () {
    for ($i = 0; $i < 100; $i++) {
        expect(NationalId::hasValidChecksum(FakeNationalId::withChecksum()))->toBeTrue()
            ->and(NationalId::hasValidChecksum(FakeNationalId::withChecksum(false)))->toBeFalse();
    }
});

it('never hands out the same fake id twice', function () {
    // At this size plain random ids repeat most of the time, which broke bulk inserts on the unique national id key.
    $ids = [];
    for ($i = 0; $i < 20000; $i++) {
        $ids[] = FakeNationalId::withChecksum();
    }

    expect(array_unique($ids))->toHaveCount(20000);
});

it('rejects non nine digit input in the checksum helper', function () {
    expect(NationalId::hasValidChecksum('12345'))->toBeFalse();
});

it('computes the documented worked example', function () {
    // Weights 1,2,1,2...: the sum is 47 and becomes 40 with a ninth digit of 2.
    expect(NationalId::hasValidChecksum('123456789'))->toBeFalse() // @fake-pii
        ->and(NationalId::hasValidChecksum('123456782'))->toBeTrue(); // @fake-pii
});

it('accepts a valid id in all the dirty spellings', function (Closure $make) {
    // int and float spellings cannot carry a leading zero, so draw ids that do not start with one.
    do {
        $id = FakeNationalId::withChecksum();
    } while ($id[0] === '0');
    $result = NationalId::inspect($make($id));

    expect($result->status)->toBe(IdStatus::Valid)
        ->and($result->normalized)->toBe($id)
        ->and($result->raw)->toBeNull();
})->with([
    'text' => fn (string $id) => $id,
    'dot zero' => fn (string $id) => $id.'.0',
    'indic digits' => fn (string $id) => strtr($id, array_flip(array_slice(NumericText::DIGITS, 0, 10))),
    'persian digits' => fn (string $id) => strtr($id, array_flip(array_slice(NumericText::DIGITS, 10, 10))),
    'inner noise' => fn (string $id) => substr($id, 0, 4)." \u{00A0}\u{200F}".substr($id, 4),
    'apostrophe' => fn (string $id) => "'".$id,
    'plus' => fn (string $id) => '+'.$id,
    'int' => fn (string $id) => (int) $id,
    'float' => fn (string $id) => (float) $id,
    'scientific exact' => fn (string $id) => substr($id, 0, 1).'.'.substr($id, 1).'E+8',
]);

it('classifies bad checksums', function () {
    $id = FakeNationalId::withChecksum(false);
    $result = NationalId::inspect($id);

    expect($result->status)->toBe(IdStatus::InvalidChecksum)
        ->and($result->normalized)->toBe($id)
        ->and($result->raw)->toBe($id);
});

it('classifies invalid formats without guessing', function (mixed $input, string $raw) {
    $result = NationalId::inspect($input);

    expect($result->status)->toBe(IdStatus::InvalidFormat)
        ->and($result->normalized)->toBeNull()
        ->and($result->raw)->toBe($raw);
})->with([
    '8 digits' => ['12345678', '12345678'], // @fake-pii
    '10 digits' => ['1234567890', '1234567890'], // @fake-pii
    'short' => ['30', '30'],
    'excel error' => ['#VALUE!', '#VALUE!'],
    'text' => ['abc123', 'abc123'],
    'lossy scientific' => ['4.01E+8', '4.01E+8'],
    'identical digits' => ['000000000', '000000000'],
    'fraction' => ['123456789.5', '123456789.5'], // @fake-pii
    'fractional float' => [1.5, '1.5'],
    'huge float' => [1.0e16, '1.0E+16'],
    'nan' => [NAN, 'NAN'],
    'long garbage' => [str_repeat('x', 60), str_repeat('x', 40)],
]);

it('treats empty values as missing', function (mixed $input) {
    $result = NationalId::inspect($input);

    expect($result->status)->toBe(IdStatus::Missing)
        ->and($result->normalized)->toBeNull()
        ->and($result->raw)->toBeNull();
})->with([null, '', ' ', "\u{200B} \u{00A0}", true, false, [[]]]);
