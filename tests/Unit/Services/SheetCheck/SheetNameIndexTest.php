<?php

use App\Services\SheetCheck\SheetNameIndex;
use App\Services\SheetCheck\SheetNameMatcher;
use App\Support\ArabicNormalizer;

// The blocking of the sheet check: it may propose too much, never too little.

/** @return list<string> every name of two or three of a few words that collide in many ways */
function sheetIndexNames(): array
{
    $words = ['محمد', 'احمد', 'سليمان', 'سلمان', 'الخطيب', 'ابو خطيب'];
    $names = [];
    foreach ($words as $first) {
        foreach ($words as $second) {
            $names[] = ArabicNormalizer::forSearch("{$first} {$second}");
            foreach ($words as $third) {
                $names[] = ArabicNormalizer::forSearch("{$first} {$second} {$third}");
            }
        }
    }

    return [...array_values(array_unique($names)), 'محمداحمد', 'محمد احمد سليمان الخطيب'];
}

it('proposes every pair that relation() and similar() accept', function () {
    $matcher = new SheetNameMatcher;
    $names = sheetIndexNames();
    $index = new SheetNameIndex($matcher, $names);
    $missed = [];
    $accepted = 0;

    foreach ($names as $known) {
        $proposed = array_flip([...$index->exact($known), ...$index->proposals($matcher->words($known))]);
        foreach ($names as $sheet) {
            if ($matcher->relation($sheet, $known) === null && ! $matcher->similar($sheet, $known)) {
                continue;
            }

            $accepted++;
            if (! isset($proposed[$sheet])) {
                $missed[] = "{$sheet} / {$known}";
            }
        }
    }

    expect($accepted)->toBeGreaterThan(1000)->and($missed)->toBe([]);
});

it('finds exact names without their spaces', function () {
    $index = new SheetNameIndex(new SheetNameMatcher, ['محمد احمد', 'سالم']);

    expect($index->exact('محمداحمد'))->toBe(['محمد احمد'])
        ->and($index->exact('سالم'))->toBe(['سالم'])
        ->and($index->exact('احمد محمد'))->toBe([]);
});

it('proposes a name once however many pairs are shared', function () {
    $matcher = new SheetNameMatcher;
    $index = new SheetNameIndex($matcher, ['محمد احمد الخطيب']);

    expect($index->proposals($matcher->words('خطيب احمد محمد')))->toBe(['محمد احمد الخطيب'])
        ->and($index->proposals($matcher->words('محمد سالم')))->toBe([]);
});
