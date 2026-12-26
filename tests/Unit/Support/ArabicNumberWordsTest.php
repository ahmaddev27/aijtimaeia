<?php

use App\Support\ArabicNumberWords;

it('writes 1 to 30 with the counted noun (nominative)', function (int $count, string $words) {
    expect(ArabicNumberWords::members($count))->toBe($words);
})->with([
    [1, 'فرد واحد'], [2, 'فردان'], [3, 'ثلاثة أفراد'], [4, 'أربعة أفراد'],
    [5, 'خمسة أفراد'], [6, 'ستة أفراد'], [7, 'سبعة أفراد'], [8, 'ثمانية أفراد'],
    [9, 'تسعة أفراد'], [10, 'عشرة أفراد'], [11, 'أحد عشر فرداً'], [12, 'اثنا عشر فرداً'],
    [13, 'ثلاثة عشر فرداً'], [14, 'أربعة عشر فرداً'], [15, 'خمسة عشر فرداً'],
    [16, 'ستة عشر فرداً'], [17, 'سبعة عشر فرداً'], [18, 'ثمانية عشر فرداً'],
    [19, 'تسعة عشر فرداً'], [20, 'عشرون فرداً'], [21, 'أحد وعشرون فرداً'],
    [22, 'اثنان وعشرون فرداً'], [23, 'ثلاثة وعشرون فرداً'], [24, 'أربعة وعشرون فرداً'],
    [25, 'خمسة وعشرون فرداً'], [26, 'ستة وعشرون فرداً'], [27, 'سبعة وعشرون فرداً'],
    [28, 'ثمانية وعشرون فرداً'], [29, 'تسعة وعشرون فرداً'], [30, 'ثلاثون فرداً'],
]);

it('writes samples from 31 to 99', function (int $count, string $words) {
    expect(ArabicNumberWords::members($count))->toBe($words);
})->with([
    [31, 'أحد وثلاثون فرداً'], [40, 'أربعون فرداً'], [42, 'اثنان وأربعون فرداً'],
    [55, 'خمسة وخمسون فرداً'], [60, 'ستون فرداً'], [68, 'ثمانية وستون فرداً'],
    [77, 'سبعة وسبعون فرداً'], [80, 'ثمانون فرداً'], [89, 'تسعة وثمانون فرداً'],
    [90, 'تسعون فرداً'], [99, 'تسعة وتسعون فرداً'],
]);

it('uses the genitive after «من»', function (int $count, string $words) {
    expect(ArabicNumberWords::members($count, genitive: true))->toBe($words);
})->with([
    [1, 'فرد واحد'], [2, 'فردين'], [5, 'خمسة أفراد'], [12, 'اثني عشر فرداً'],
    [22, 'اثنين وعشرين فرداً'], [30, 'ثلاثين فرداً'], [44, 'أربعة وأربعين فرداً'],
]);

it('rejects counts outside 1 to 99', function (int $count) {
    ArabicNumberWords::members($count);
})->with([0, -1, 100])->throws(InvalidArgumentException::class);

it('writes whole amounts in words', function (int $number, string $words) {
    expect(ArabicNumberWords::cardinal($number))->toBe($words);
})->with([
    [0, 'صفر'], [1, 'واحد'], [25, 'خمسة وعشرون'], [100, 'مائة'], [350, 'ثلاثمائة وخمسون'],
    [1000, 'ألف'], [2000, 'ألفان'], [3000, 'ثلاثة آلاف'], [11000, 'أحد عشر ألفاً'],
    [1250, 'ألف ومائتان وخمسون'], [2_000_000, 'مليونان'],
    [101000, 'مائة ألف وألف'], [201500, 'مائتا ألف وألف وخمسمائة'],
]);

it('refuses an amount it cannot write', function (int $number) {
    ArabicNumberWords::cardinal($number);
})->with([[-1], [ArabicNumberWords::CARDINAL_MAX + 1]])->throws(InvalidArgumentException::class);
