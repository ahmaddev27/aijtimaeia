<?php

use App\Support\ArabicNormalizer;

$cases = [
    '  محمد   أحمد ' => 'محمد احمد',
    'مُحَمَّد' => 'محمد',
    'علِيّ' => 'علي',
    'محـــمد' => 'محمد',
    'إبراهيم' => 'ابراهيم',
    'ابراهيم' => 'ابراهيم',
    'آمنة' => 'امنه',
    'فاطمة' => 'فاطمه',
    'موسى' => 'موسي',
    'مرأة' => 'مراه',
    'مراة' => 'مراه',
    'مؤمن' => 'مومن',
    'مومن' => 'مومن',
    'هيئة' => 'هييه',
    'شيء' => 'شي',
    'عبد الرحمن' => 'عبدالرحمن',
    'عبد  الله محمد' => 'عبدالله محمد',
    'عبدالله' => 'عبدالله',
    'عبدالرحمن' => 'عبدالرحمن',
    'عبد ربه' => 'عبد ربه',
    'عبد ال' => 'عبد ال',
    'أبو علي' => 'ابوعلي',
    'أبوعلي' => 'ابوعلي',
    'ابو' => 'ابو',
    'أبو عبد الله' => 'ابوعبدالله',
    'أبو عين' => 'ابوعين',
    'أبوعين' => 'ابوعين',
    "محمد\u{200F} أحمد" => 'محمد احمد',
    "محمد\u{00A0}أحمد" => 'محمد احمد',
    "محمد\u{200D}أحمد" => 'محمداحمد',
    'علي١٢' => 'علي12',
    'علي۱۲' => 'علي12',
    'محمد-أحمد' => 'محمد احمد',
    'محمد (أبو علي)' => 'محمد ابوعلي',
    'MOHAMMAD Ali' => 'mohammad ali',
    "\u{FEFB}" => 'لا',
    'ایک' => 'ايك',
    '' => '',
    'ابو ابو علي' => 'ابوابو علي',
];

it('normalizes names for search', function (string $input, string $expected) {
    expect(ArabicNormalizer::forSearch($input))->toBe($expected);
})->with(array_map(fn ($k, $v) => [(string) $k, $v], array_keys($cases), $cases));

it('is idempotent for search', function (string $input) {
    $once = ArabicNormalizer::forSearch($input);
    expect(ArabicNormalizer::forSearch($once))->toBe($once);
})->with(array_map(fn ($k) => [(string) $k], array_keys($cases)));

it('never returns null and accepts any type', function (mixed $input, string $expected) {
    expect(ArabicNormalizer::forSearch($input))->toBe($expected)
        ->and(ArabicNormalizer::forDisplay($input))->toBeString();
})->with([[null, ''], [12, '12'], [1.5, '1 5'], [true, ''], [[], '']]);

it('normalizes names for display', function (string $input, string $expected) {
    expect(ArabicNormalizer::forDisplay($input))->toBe($expected);
})->with([
    ['  أبو  علي ', 'أبو علي'],
    ['مُحَمَّد', 'محمد'],
    ['إبراهيم', 'إبراهيم'],
    ['فاطمة', 'فاطمة'],
    ['موسى', 'موسى'],
    ['محـــمد', 'محمد'],
    ["عبد\u{00A0}الله", 'عبد الله'],
    ['علي١٢', 'علي12'],
    ['Ali-Ahmad', 'Ali-Ahmad'],
    ['ایک', 'ايك'],
    ['', ''],
]);
