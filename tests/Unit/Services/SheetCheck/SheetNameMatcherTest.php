<?php

use App\Enums\SheetNameRelation;
use App\Services\SheetCheck\SheetNameMatcher;
use App\Support\ArabicNormalizer;

// The name rules of the sheet check, on invented names.

beforeEach(function () {
    $this->matcher = new SheetNameMatcher;
});

it('relates two names by the first rule that holds', function (string $sheet, string $known, ?SheetNameRelation $relation) {
    expect($this->matcher->relation(ArabicNormalizer::forSearch($sheet), ArabicNormalizer::forSearch($known)))->toBe($relation);
})->with([
    'the same' => ['محمد احمد الخطيب', 'محمد أحمد الخطيب', SheetNameRelation::Exact],
    'only a space apart' => ['محمد عبد ربه', 'محمد عبدربه', SheetNameRelation::Exact],
    'another order' => ['الخطيب محمد احمد', 'محمد احمد الخطيب', SheetNameRelation::SameWords],
    'without the article' => ['محمد احمد خطيب', 'محمد احمد الخطيب', SheetNameRelation::SameWords],
    'without «ابو»' => ['محمد احمد شمالي', 'محمد احمد ابو شمالي', SheetNameRelation::SameWords],
    'one letter' => ['محمد احمد سليمان', 'محمد احمد سلمان', SheetNameRelation::Spelling],
    'two neighbours swapped' => ['محمد احمد سلمان', 'محمد احمد سلامن', SheetNameRelation::Spelling],
    'shorter' => ['محمد احمد الخطيب', 'محمد احمد علي الخطيب', SheetNameRelation::Contained],
    'family name first and one word less' => ['الخطيب محمد احمد', 'محمد احمد علي الخطيب', SheetNameRelation::Contained],
    'shorter with one letter off' => ['محمد احمد سليمان', 'محمد احمد علي سلمان', SheetNameRelation::Contained],
    'first and last' => ['محمد سالم النجار', 'محمد احمد علي النجار', SheetNameRelation::FirstLast],
    'a two-word name one letter off' => ['احمد سليمان', 'احمد سلمان', null],
    'a single shared word' => ['محمد الخطيب', 'سالم الخطيب', null],
    'a single word' => ['ابو علي', 'علي', null],
    'no name' => ['', 'محمد احمد', null],
]);

it('calls similar only two shared words with the same last one, or three shared words', function () {
    expect($this->matcher->similar('ماجد وليد سامر نصار', 'ماجد وليد سامر حداد'))->toBeTrue()
        ->and($this->matcher->similar('ماجد وليد نصار', 'ماجد سامر خالد نصار'))->toBeTrue()
        ->and($this->matcher->similar('ماجد وليد نصار', 'ماجد وليد حداد'))->toBeFalse()
        ->and($this->matcher->similar('نصار', 'ماجد وليد نصار'))->toBeFalse();
});

it('finds two words alike only from three letters and one edit apart', function (string $one, string $other, bool $alike) {
    expect($this->matcher->alike($one, $other))->toBe($alike)->and($this->matcher->alike($other, $one))->toBe($alike);
})->with([
    'inserted' => ['حسن', 'حسين', true],
    'changed' => ['احمد', 'محمد', true],
    'swapped' => ['سلمان', 'سلامن', true],
    'two letters' => ['سالم', 'سامر', false],
    'too short' => ['من', 'عن', false],
    'the same word' => ['سالم', 'سالم', false],
]);

it('takes the closest relation of several known names', function () {
    expect($this->matcher->closest('محمد احمد خطيب', 'محمد سالم خطيب', 'محمد احمد خطيب'))->toBe(SheetNameRelation::Exact)
        ->and($this->matcher->closest('محمد احمد خطيب'))->toBeNull();
});
