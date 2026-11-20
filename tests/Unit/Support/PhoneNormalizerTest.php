<?php

use App\Support\NumericText;
use App\Support\PhoneNormalizer;
use Tests\Support\FakePhone;

it('normalizes accepted spellings to the local format', function (Closure $make) {
    $phone = FakePhone::local();
    expect(PhoneNormalizer::normalize($make($phone)))->toBe($phone);
})->with([
    'local' => fn (string $p) => $p,
    'lost zero' => fn (string $p) => substr($p, 1),
    'lost zero dot zero' => fn (string $p) => substr($p, 1).'.0',
    'int' => fn (string $p) => (int) $p,
    'float' => fn (string $p) => (float) $p,
    'plus 970' => fn (string $p) => '+970 '.substr($p, 1),
    '00970' => fn (string $p) => '00970 '.substr($p, 1),
    '970' => fn (string $p) => '970 '.substr($p, 1),
    'plus 972' => fn (string $p) => '+972 '.substr($p, 1),
    'trunk zero' => fn (string $p) => '+970 (0)'.substr($p, 1),
    'dashes' => fn (string $p) => substr($p, 0, 3).'-'.substr($p, 3, 3).'-'.substr($p, 6),
    'dots' => fn (string $p) => substr($p, 0, 3).'.'.substr($p, 3, 3).'.'.substr($p, 6),
    'parens' => fn (string $p) => '('.substr($p, 0, 3).') '.substr($p, 3, 3).' '.substr($p, 6),
    'indic digits' => fn (string $p) => strtr($p, array_flip(array_slice(NumericText::DIGITS, 0, 10))),
    'hidden' => fn (string $p) => "\u{200F}".$p."\u{200B}",
    'scientific' => fn (string $p) => substr($p, 1, 1).'.'.substr($p, 2).'E+8',
]);

it('returns null for unusable values', function (mixed $input) {
    expect(PhoneNormalizer::normalize($input))->toBeNull();
})->with([
    'not received' => 'لم تستلم',
    'with label' => 'جوال 0591234567', // @fake-pii
    'landline' => '082345678',
    'eleven digits' => '05912345678', // @fake-pii
    'eight digits' => '59123456', // @fake-pii
    'repeated' => '0500000000', // @fake-pii
    'repeated lost zero' => '588888888', // @fake-pii
    'date object' => new DateTimeImmutable('2020-01-01'), // @fake-pii
    'date text' => '2020-01-01', // @fake-pii
    'null' => null,
    'empty' => '',
    'bool' => true,
    'array' => [[]],
    'fractional float' => 599123456.5, // @fake-pii
    'infinite' => INF,
    'bad prefix' => '+44 5912345678', // @fake-pii
]);

it('extracts several numbers from one cell', function () {
    $a = '0591111112'; // @fake-pii
    $b = '0562222223'; // @fake-pii
    $c = '0593333334'; // @fake-pii

    expect(PhoneNormalizer::extract("$a / $b"))->toBe([$a, $b])
        ->and(PhoneNormalizer::extract("$a\n$b\\$a", 5))->toBe([$a, $b])
        ->and(PhoneNormalizer::normalize("$a / $b"))->toBe($a)
        ->and(PhoneNormalizer::extract("$a, $b; $c"))->toBe([$a, $b])
        ->and(PhoneNormalizer::extract("$a | $c", 1))->toBe([$a])
        ->and(PhoneNormalizer::extract("123 ، $a"))->toBe([$a])
        ->and(PhoneNormalizer::extract("xx / $a"))->toBe([])
        ->and(PhoneNormalizer::extract($a, 0))->toBe([]);
});
