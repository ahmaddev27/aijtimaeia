<?php

use App\Support\OutgoingNumberInput;

it('reads a bare number as the current year and a number with a year as given', function (string $text, int $number, int $year) {
    $parsed = OutgoingNumberInput::parse($text, 2026);

    expect($parsed->number)->toBe($number)->and($parsed->year)->toBe($year);
})->with([
    'bare' => ['15', 15, 2026],
    'with year' => ['15/2026', 15, 2026],
    'other year' => ['7/2025', 7, 2025],
    'spaces' => [' 15 / 2025 ', 15, 2025],
    'hindi digits' => ['١٥/٢٠٢٥', 15, 2025],
    'persian digits' => ['۱۵', 15, 2026],
]);

it('treats anything else as not an outgoing number', function (?string $text) {
    expect(OutgoingNumberInput::parse($text, 2026))->toBeNull();
})->with([
    'null' => [null],
    'empty' => [''],
    'letters' => ['abc'],
    'zero' => ['0'],
    'negative' => ['-5'],
    'two slashes' => ['1/2/2026'],
    'short year' => ['15/26'],
    'sql' => ["1' or '1'='1"],
    'too long' => ['99999999999'],
    'above the column' => ['4294967296'],
]);

it('prints the label as number slash year', function () {
    expect(OutgoingNumberInput::label(15, 2026))->toBe('15/2026');
});
