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

it('reads a name as the person\'s own only when the words allow it', function (string $sheet, string $known, bool $own) {
    [$one, $other] = [ArabicNormalizer::forSearch($sheet), ArabicNormalizer::forSearch($known)];
    $relation = $this->matcher->relation($one, $other);

    expect($this->matcher->ownWords($relation, $this->matcher->words($one), $this->matcher->words($other)))->toBe($own);
})->with([
    'the same' => ['محمد احمد الخطيب', 'محمد احمد الخطيب', true],
    'the same words in the same order' => ['محمد احمد خطيب', 'محمد احمد الخطيب', true],
    'family name first on the sheet' => ['الخطيب محمد احمد', 'محمد احمد الخطيب', true],
    'family name first in the registry' => ['محمد احمد الخطيب', 'الخطيب محمد احمد', true],
    'father and son' => ['سالم محمد النجار', 'محمد سالم النجار', false],
    'one letter, same first word' => ['محمد احمد سليمان', 'محمد احمد سلمان', true],
    'one letter in the first word' => ['احمد سالم النجار', 'محمد سالم النجار', false],
    'shorter in the same order' => ['محمد احمد الخطيب', 'محمد احمد علي الخطيب', true],
    'shorter with one letter off' => ['محمد احمد سليمان', 'محمد احمد علي سلمان', true],
    'shorter in another order' => ['محمد سالم احمد النجار', 'محمد احمد سالم علي النجار', false],
    'shorter with two names alike the other way round' => ['سالم محمد احمد النجار', 'سالم احمد محمد علي النجار', false],
    'longer with two names alike the other way round' => ['سالم احمد محمد علي النجار', 'سالم محمد احمد النجار', false],
    'shorter with a repeated name one letter off' => ['سالم محمد محمد النجار', 'سالم محمد احمد علي النجار', true],
    'shorter with another first word' => ['احمد علي الخطيب', 'محمد احمد علي الخطيب', false],
    'first and last only' => ['محمد سالم النجار', 'محمد احمد علي النجار', false],
    'no relation' => ['محمد الخطيب', 'سالم الخطيب', false],
]);

it('knows when no letter had to change', function (string $one, string $other, bool $same) {
    [$first, $second] = [ArabicNormalizer::forSearch($one), ArabicNormalizer::forSearch($other)];

    expect($this->matcher->sameLetters($first, $second))->toBe($same)
        ->and($this->matcher->sameLetters($second, $first))->toBe($same);
})->with([
    'the same' => ['محمد احمد الخطيب', 'محمد احمد الخطيب', true],
    'only a space apart' => ['محمد عبد ربه', 'محمد عبدربه', true],
    'shorter' => ['محمد احمد الخطيب', 'محمد احمد علي الخطيب', true],
    'family name first' => ['الخطيب محمد احمد', 'محمد احمد الخطيب', true],
    'without the article' => ['محمد احمد خطيب', 'محمد احمد الخطيب', true],
    'one letter' => ['محمد احمد سليمان', 'محمد احمد سلمان', false],
    'shorter with one letter off' => ['محمد احمد سليمان', 'محمد احمد علي سلمان', false],
    'each has a word of its own' => ['محمد سالم النجار', 'محمد احمد النجار', false],
]);

it('knows a name with middle names left out', function (string $one, string $other, bool $shortens) {
    [$first, $second] = [ArabicNormalizer::forSearch($one), ArabicNormalizer::forSearch($other)];

    expect($this->matcher->shortens($first, $second))->toBe($shortens)
        ->and($this->matcher->shortens($second, $first))->toBe($shortens);
})->with([
    'one name left out' => ['محمد احمد الخطيب', 'محمد احمد علي الخطيب', true],
    'two names left out' => ['محمد احمد الخطيب', 'محمد احمد علي حسن الخطيب', true],
    'nothing left out' => ['محمد احمد الخطيب', 'محمد احمد الخطيب', false],
    'two words are too few' => ['محمد الخطيب', 'محمد احمد الخطيب', false],
    'another first word' => ['احمد علي الخطيب', 'محمد احمد علي الخطيب', false],
    'another last word' => ['محمد احمد علي', 'محمد احمد علي الخطيب', false],
    'another order' => ['محمد احمد علي الخطيب', 'محمد علي حسن احمد الخطيب', false],
    'family name first' => ['الخطيب محمد احمد', 'محمد احمد علي الخطيب', false],
    'one letter off' => ['محمد احمد سليمان', 'محمد احمد علي سلمان', false],
    'a word written without the article' => ['محمد احمد خطيب', 'محمد احمد علي الخطيب', false],
    'the last word merged with «ابو»' => ['محمد احمد شمالي', 'محمد احمد علي ابو شمالي', false],
]);
